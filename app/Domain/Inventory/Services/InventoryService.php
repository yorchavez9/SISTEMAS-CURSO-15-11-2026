<?php

namespace App\Domain\Inventory\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\Warehouse;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ÚNICO punto que modifica el stock (docs/analisis/04 §5.6, 07 §8).
 *
 * - Bloquea la fila de product_stocks (SELECT … FOR UPDATE) y escribe el
 *   movimiento del kardex con el saldo resultante, en la misma transacción.
 * - Las líneas se procesan ordenadas por producto para evitar deadlocks
 *   entre operaciones concurrentes.
 * - Costo promedio ponderado: cambia solo con las entradas.
 * - Stock negativo: según company_settings.allow_negative_stock.
 * - Cálculo con brick/math (sin float).
 */
class InventoryService
{
    private const QTY_SCALE = 4;

    private const COST_SCALE = 6;

    public function __construct(private readonly CompanyContext $context) {}

    /**
     * @param  list<array{product: Product, quantity: string, unit_cost?: string|null}>  $lines  cantidades positivas
     * @return list<StockMovement>
     */
    public function move(
        Warehouse $warehouse,
        MovementType $type,
        array $lines,
        ?Model $source = null,
        ?User $user = null,
        ?string $notes = null,
    ): array {
        usort($lines, fn (array $a, array $b) => $a['product']->id <=> $b['product']->id);
        $allowNegative = (bool) $this->context->companyOrFail()->settingsOrDefault()->allow_negative_stock;

        return DB::transaction(function () use ($warehouse, $type, $lines, $source, $user, $notes, $allowNegative): array {
            $movements = [];

            foreach ($lines as $line) {
                $movements[] = $this->moveLine($warehouse, $type, $line, $source, $user, $notes, $allowNegative);
            }

            return $movements;
        });
    }

    /**
     * Stock del sistema bloqueado para lectura consistente (conteos).
     */
    public function lockedQuantity(Warehouse $warehouse, Product $product): string
    {
        return $this->lockStock($warehouse, $product)->quantity;
    }

    /**
     * @param  array{product: Product, quantity: string, unit_cost?: string|null}  $line
     */
    private function moveLine(
        Warehouse $warehouse,
        MovementType $type,
        array $line,
        ?Model $source,
        ?User $user,
        ?string $notes,
        bool $allowNegative,
    ): StockMovement {
        $product = $line['product'];

        if (! $product->tracks_stock) {
            throw ValidationException::withMessages(['items' => "«{$product->name}» no controla stock (es un servicio o se desactivó el control)."]);
        }

        $quantity = BigDecimal::of($line['quantity'])->toScale(self::QTY_SCALE, RoundingMode::HalfUp);

        if ($quantity->isLessThanOrEqualTo(0)) {
            throw ValidationException::withMessages(['items' => "La cantidad de «{$product->name}» debe ser mayor que cero."]);
        }

        $stock = $this->lockStock($warehouse, $product);
        $currentQty = BigDecimal::of($stock->quantity);
        $currentAvg = BigDecimal::of($stock->avg_cost);

        if ($type->isIncoming()) {
            $cost = isset($line['unit_cost'])
                ? BigDecimal::of($line['unit_cost'])
                : $currentAvg;
            $newQty = $currentQty->plus($quantity);
            $newAvg = $currentQty->isLessThanOrEqualTo(0) || $newQty->isLessThanOrEqualTo(0)
                ? $cost
                : $currentQty->multipliedBy($currentAvg)->plus($quantity->multipliedBy($cost))
                    ->dividedBy($newQty, self::COST_SCALE, RoundingMode::HalfUp);
            $signed = $quantity;
        } else {
            $cost = $currentAvg;
            $newQty = $currentQty->minus($quantity);
            $newAvg = $currentAvg;
            $signed = $quantity->negated();

            if ($newQty->isNegative() && ! $allowNegative) {
                throw ValidationException::withMessages([
                    'items' => "Stock insuficiente de «{$product->name}» en {$warehouse->name}: disponible "
                        .$this->trim($currentQty).', se requiere '.$this->trim($quantity).'.',
                ]);
            }
        }

        $cost = $cost->toScale(self::COST_SCALE, RoundingMode::HalfUp);

        $movement = StockMovement::create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'type' => $type,
            'quantity' => (string) $signed,
            'unit_cost' => (string) $cost,
            'total_cost' => (string) $quantity->multipliedBy($cost)->toScale(self::COST_SCALE, RoundingMode::HalfUp),
            'balance_quantity' => (string) $newQty,
            'balance_avg_cost' => (string) $newAvg->toScale(self::COST_SCALE, RoundingMode::HalfUp),
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'notes' => $notes !== null ? mb_substr($notes, 0, 255) : null,
            'user_id' => $user?->id,
            'occurred_at' => now(),
        ]);

        $stock->forceFill([
            'quantity' => (string) $newQty,
            'avg_cost' => (string) $newAvg->toScale(self::COST_SCALE, RoundingMode::HalfUp),
        ])->save();

        return $movement;
    }

    private function lockStock(Warehouse $warehouse, Product $product): ProductStock
    {
        $query = fn () => ProductStock::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->first();

        $stock = $query();

        if ($stock !== null) {
            return $stock;
        }

        try {
            ProductStock::create(['warehouse_id' => $warehouse->id, 'product_id' => $product->id]);
        } catch (UniqueConstraintViolationException) {
            // Otra transacción la creó en paralelo: se relee con bloqueo.
        }

        return $query() ?? throw new \RuntimeException('No se pudo inicializar el stock.');
    }

    private function trim(BigDecimal $value): string
    {
        return rtrim(rtrim((string) $value, '0'), '.');
    }
}
