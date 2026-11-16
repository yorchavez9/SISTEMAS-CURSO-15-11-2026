<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Services\DocumentLogger;
use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\Sale;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anula una venta cuyo comprobante aún no se emitió (o una nota de venta):
 * reingresa el stock al costo con que salió, anula los pagos y devuelve el
 * dinero desde la caja.
 *
 * Con comprobante electrónico emitido la anulación irá por baja (RA), resumen
 * (RC) o nota de crédito y revertirá todo al ser aceptada (Fase 8).
 */
class VoidSaleAction
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly CashSessionService $cash,
    ) {}

    public function execute(User $user, Sale $sale, string $reason): Sale
    {
        return DB::transaction(function () use ($user, $sale, $reason): Sale {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($locked->status !== SaleStatus::Completed) {
                throw ValidationException::withMessages(['sale' => "La venta {$locked->code()} ya está anulada."]);
            }

            // Solo si el comprobante no existe para SUNAT (no emitido, con error o rechazado).
            $document = ElectronicDocument::query()->where('source_type', $locked->getMorphClass())
                ->where('source_id', $locked->id)->lockForUpdate()->first();

            if ($document !== null && ! $document->status->allowsLocalVoid()) {
                throw ValidationException::withMessages(['sale' => "El comprobante {$document->fullNumber()} está «{$document->status->label()}»: anúlalo desde Facturación (baja, resumen o nota de crédito)."]);
            }

            $this->returnStock($locked, $user);
            $this->refundPayments($locked, $user);

            $locked->update([
                'status' => SaleStatus::Voided,
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => $reason,
                'balance' => '0',
            ]);
            $locked->installments()->update(['status' => 'anulada']);

            if ($document !== null && $document->status !== ElectronicStatus::Voided) {
                $document->forceFill(['status' => ElectronicStatus::Voided, 'next_check_at' => null])->save();
                app(DocumentLogger::class)->log($document, 'anulacion', "Anulado en el sistema junto con la venta {$locked->code()}: no existía en SUNAT.", 'warning', ['motivo' => $reason], $user);
            }

            activity('ventas')->performedOn($locked)->causedBy($user)->event('voided')
                ->withProperties(['motivo' => $reason, 'total' => $locked->total])
                ->log("Venta {$locked->code()} anulada");

            return $locked;
        });
    }

    /**
     * Anulación fiscal ACEPTADA por SUNAT (baja o resumen): la venta se
     * anula, el stock vuelve y lo cobrado queda como devolución pendiente en
     * el comprobante, para que la caja la pague (no hay turno en este punto).
     */
    public function afterFiscalVoid(Sale $sale, ElectronicDocument $document, string $reason, ?User $user = null): void
    {
        DB::transaction(function () use ($sale, $document, $reason, $user): void {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($locked->status === SaleStatus::Voided) {
                return;
            }

            $this->returnStock($locked, $user);

            $paid = BigDecimal::zero();
            foreach ($locked->payments()->where('status', 'confirmado')->get() as $payment) {
                $paid = $paid->plus($payment->amount);
                $payment->update(['status' => 'anulado']);
            }

            $locked->update([
                'status' => SaleStatus::Voided,
                'voided_at' => now(),
                'voided_by' => $user?->id,
                'void_reason' => $reason,
                'balance' => '0',
            ]);
            $locked->installments()->update(['status' => 'anulada']);

            $document->forceFill([
                'refund_mode' => 'efectivo',
                'refund_status' => $paid->isPositive() ? 'pendiente' : 'no_aplica',
                'refund_amount' => (string) $paid->toScale(2),
            ])->save();

            activity('ventas')->performedOn($locked)->causedBy($user)->event('voided')
                ->withProperties(['motivo' => $reason, 'comprobante' => $document->fullNumber(), 'devolucion' => (string) $paid])
                ->log("Venta {$locked->code()} anulada por SUNAT ({$document->fullNumber()})");
        });
    }

    private function returnStock(Sale $sale, ?User $user): void
    {
        $movements = StockMovement::query()
            ->where('source_type', $sale->getMorphClass())
            ->where('source_id', $sale->id)
            ->where('type', MovementType::Sale)
            ->get();

        if ($movements->isEmpty()) {
            return;
        }

        $warehouse = Warehouse::withTrashed()->findOrFail($sale->warehouse_id);
        $products = Product::withTrashed()->whereIn('id', $movements->pluck('product_id'))->get()->keyBy('id');

        $lines = array_values($movements->map(fn (StockMovement $m) => [
            'product' => $products->get($m->product_id) ?? throw new \RuntimeException('Producto no encontrado.'),
            'quantity' => (string) BigDecimal::of($m->quantity)->abs(),
            'unit_cost' => $m->unit_cost,
        ])->all());

        $this->inventory->move($warehouse, MovementType::SaleReturn, $lines, $sale, $user, "Anulación de {$sale->code()}");
    }

    private function refundPayments(Sale $sale, User $user): void
    {
        /** @var Collection<int, Payment> $payments */
        $payments = $sale->payments()->with('method')->where('status', 'confirmado')->get();

        if ($payments->isEmpty()) {
            return;
        }

        $session = $this->refundSession($sale, $user);

        foreach ($payments as $payment) {
            $payment->update(['status' => 'anulado']);

            if ($payment->cash_session_id === null) {
                continue;
            }

            $this->cash->record(
                $session,
                CashMovementType::SaleRefund,
                $payment->method,
                BigDecimal::of($payment->amount)->negated(),
                "Anulación de {$sale->code()}",
                $user,
                $sale,
            );
        }
    }

    /**
     * El dinero sale del turno original si sigue abierto; si no, del turno
     * abierto de quien anula.
     */
    private function refundSession(Sale $sale, User $user): CashSession
    {
        $sessionIds = $sale->payments()->whereNotNull('cash_session_id')->pluck('cash_session_id')->unique();
        $original = CashSession::query()->whereIn('id', $sessionIds)->where('status', CashSession::OPEN)->first();

        if ($original !== null) {
            return $this->cash->lockOpen($original);
        }

        $current = $this->cash->currentFor($user)
            ?? throw ValidationException::withMessages(['sale' => 'El turno de la venta está cerrado: abre tu caja para devolver el dinero.']);

        return $this->cash->lockOpen($current);
    }
}
