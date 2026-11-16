<?php

namespace App\Domain\Inventory\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Services\SequenceService;
use App\Domain\Inventory\Enums\AdjustmentKind;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\InventoryAdjustment;
use App\Domain\Inventory\Models\InventoryAdjustmentItem;
use App\Domain\Inventory\Models\Warehouse;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Entradas, salidas y conteos físicos. Afectan el stock solo al aprobarse
 * (permiso inventory.approve).
 */
class AdjustmentService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  list<array{product_id: int, quantity: string, unit_cost: string|null}>  $items
     */
    public function create(
        User $user,
        Warehouse $warehouse,
        AdjustmentKind $kind,
        string $reason,
        ?string $notes,
        array $items,
        bool $approveNow,
    ): InventoryAdjustment {
        return DB::transaction(function () use ($user, $warehouse, $kind, $reason, $notes, $items, $approveNow): InventoryAdjustment {
            $adjustment = InventoryAdjustment::create([
                'number' => app(SequenceService::class)->next('ajuste', fn () => InventoryAdjustment::query()->max('number')),
                'warehouse_id' => $warehouse->id,
                'kind' => $kind,
                'reason' => $reason,
                'notes' => $notes,
                'status' => 'borrador',
                'created_by' => $user->id,
            ]);

            foreach ($items as $item) {
                $adjustment->items()->create($item);
            }

            activity('inventario')->performedOn($adjustment)->causedBy($user)->event('created')
                ->withProperties(['tipo' => $kind->value, 'motivo' => $reason, 'items' => count($items)])
                ->log("Ajuste {$adjustment->code()} registrado");

            if ($approveNow) {
                $this->approve($user, $adjustment);
            }

            return $adjustment;
        });
    }

    public function approve(User $user, InventoryAdjustment $adjustment): void
    {
        DB::transaction(function () use ($user, $adjustment): void {
            $locked = InventoryAdjustment::query()->lockForUpdate()->findOrFail($adjustment->id);

            if ($locked->status !== 'borrador') {
                throw ValidationException::withMessages(['adjustment' => "El ajuste {$locked->code()} ya fue procesado."]);
            }

            $warehouse = Warehouse::query()->findOrFail($locked->warehouse_id);
            /** @var Collection<int, InventoryAdjustmentItem> $items */
            $items = $locked->items()->with('product')->orderBy('product_id')->get();

            foreach ($items as $item) {
                /** @var Product $product */
                $product = $item->product;

                match ($locked->kind) {
                    AdjustmentKind::Entry => $this->inventory->move($warehouse, $locked->reason === 'inventario_inicial' ? MovementType::InitialStock : MovementType::Entry, [
                        ['product' => $product, 'quantity' => $item->quantity, 'unit_cost' => $item->unit_cost],
                    ], $locked, $user, $locked->notes),
                    AdjustmentKind::Exit => $this->inventory->move($warehouse, MovementType::Exit, [
                        ['product' => $product, 'quantity' => $item->quantity],
                    ], $locked, $user, $locked->notes),
                    AdjustmentKind::Count => $this->applyCount($warehouse, $locked, $item, $product, $user),
                };
            }

            $locked->update(['status' => 'aprobado', 'approved_by' => $user->id, 'approved_at' => now()]);

            activity('inventario')->performedOn($locked)->causedBy($user)->event('approved')
                ->log("Ajuste {$locked->code()} aprobado");
        });
    }

    public function cancel(User $user, InventoryAdjustment $adjustment): void
    {
        if ($adjustment->status !== 'borrador') {
            throw ValidationException::withMessages(['adjustment' => 'Solo se anulan ajustes en borrador. Uno aprobado se corrige con otro ajuste.']);
        }

        $adjustment->update(['status' => 'anulado']);
        activity('inventario')->performedOn($adjustment)->causedBy($user)->event('cancelled')->log("Ajuste {$adjustment->code()} anulado");
    }

    /**
     * Conteo: la cantidad contada reemplaza al stock del sistema mediante un
     * movimiento por la diferencia (sobrante o faltante).
     */
    private function applyCount(Warehouse $warehouse, InventoryAdjustment $adjustment, InventoryAdjustmentItem $item, Product $product, User $user): void
    {
        $system = BigDecimal::of($this->inventory->lockedQuantity($warehouse, $product));
        $difference = BigDecimal::of($item->quantity)->minus($system);

        $item->update(['system_quantity' => (string) $system, 'difference' => (string) $difference]);

        if ($difference->isZero()) {
            return;
        }

        $this->inventory->move(
            $warehouse,
            $difference->isPositive() ? MovementType::CountGain : MovementType::CountLoss,
            [['product' => $product, 'quantity' => (string) $difference->abs(), 'unit_cost' => $item->unit_cost]],
            $adjustment,
            $user,
            'Conteo físico',
        );
    }
}
