<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentMethod;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleInstallment;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cobro de una venta al crédito (cuentas por cobrar). El pago se aplica a
 * las cuotas en orden de vencimiento y entra a la caja del cobrador.
 */
class CollectPaymentAction
{
    public function __construct(private readonly CashSessionService $cash) {}

    /**
     * @param  array{payment_method_id: int, amount: string, received_amount: string|null, reference: string|null}  $data
     */
    public function execute(User $user, Sale $sale, array $data): Payment
    {
        $method = PaymentMethod::query()->where('is_active', true)->find($data['payment_method_id'])
            ?? throw ValidationException::withMessages(['payment_method_id' => 'Medio de pago no válido.']);
        $amount = BigDecimal::of($data['amount'])->toScale(2, RoundingMode::HalfUp);

        if ($amount->isLessThanOrEqualTo(0)) {
            throw ValidationException::withMessages(['amount' => 'El monto debe ser mayor que cero.']);
        }

        if ($method->requires_reference && blank($data['reference'])) {
            throw ValidationException::withMessages(['reference' => "Indica la referencia de «{$method->name}»."]);
        }

        $received = null;
        if ($method->givesChange()) {
            $received = $data['received_amount'] !== null ? BigDecimal::of($data['received_amount'])->toScale(2, RoundingMode::HalfUp) : $amount;

            if ($received->isLessThan($amount)) {
                throw ValidationException::withMessages(['received_amount' => 'El monto recibido es menor que el importe.']);
            }
        }

        return DB::transaction(function () use ($user, $sale, $method, $amount, $received, $data): Payment {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($locked->status !== SaleStatus::Completed) {
                throw ValidationException::withMessages(['amount' => 'La venta está anulada.']);
            }

            $balance = BigDecimal::of($locked->balance);

            if ($amount->isGreaterThan($balance)) {
                throw ValidationException::withMessages(['amount' => 'El monto supera el saldo pendiente (S/ '.$balance->toScale(2).').']);
            }

            $current = $this->cash->currentFor($user)
                ?? throw ValidationException::withMessages(['amount' => 'Abre tu turno de caja para registrar el cobro.']);
            $session = $this->cash->lockOpen($current);

            $payment = $locked->payments()->create([
                'payment_method_id' => $method->id,
                'cash_session_id' => $session->id,
                'amount' => (string) $amount,
                'received_amount' => $received !== null ? (string) $received : null,
                'change_amount' => $received !== null ? (string) $received->minus($amount) : null,
                'reference' => $data['reference'],
                'paid_at' => now(),
                'user_id' => $user->id,
                'status' => 'confirmado',
            ]);

            $this->cash->record($session, CashMovementType::CollectionIncome, $method, $amount, "Cobro de {$locked->code()}", $user, $locked);
            $this->applyToInstallments($locked, $amount);

            $paid = BigDecimal::of($locked->paid_amount)->plus($amount);
            $newBalance = BigDecimal::of($locked->total)->minus($paid);

            $locked->update([
                'paid_amount' => (string) $paid,
                'balance' => (string) $newBalance,
                'payment_status' => $newBalance->isZero() ? PaymentStatus::Paid : PaymentStatus::Partial,
            ]);

            activity('ventas')->performedOn($locked)->causedBy($user)->event('collected')
                ->withProperties(['monto' => (string) $amount, 'medio' => $method->name])
                ->log("Cobro de S/ {$amount} en {$locked->code()}");

            return $payment;
        });
    }

    private function applyToInstallments(Sale $sale, BigDecimal $amount): void
    {
        $remaining = $amount;

        /** @var Collection<int, SaleInstallment> $installments */
        $installments = $sale->installments()->where('status', '!=', 'pagada')->lockForUpdate()->get();

        foreach ($installments as $installment) {
            if (! $remaining->isPositive()) {
                break;
            }

            $pending = BigDecimal::of($installment->amount)->minus($installment->paid_amount);
            $applied = $remaining->isGreaterThan($pending) ? $pending : $remaining;
            $paid = BigDecimal::of($installment->paid_amount)->plus($applied);

            $installment->update([
                'paid_amount' => (string) $paid,
                'status' => $paid->isGreaterThanOrEqualTo($installment->amount) ? 'pagada' : 'parcial',
            ]);

            $remaining = $remaining->minus($applied);
        }
    }
}
