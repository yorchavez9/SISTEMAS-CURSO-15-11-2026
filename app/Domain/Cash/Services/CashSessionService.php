<?php

namespace App\Domain\Cash\Services;

use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Cash\Models\CashCount;
use App\Domain\Cash\Models\CashMovement;
use App\Domain\Cash\Models\CashRegister;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Sales\Models\PaymentMethod;
use App\Domain\Sales\Services\PaymentMethodService;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turnos de caja (docs/analisis/04 §5.7).
 *
 * - Una sola sesión abierta por caja y por usuario (bloqueo de la caja +
 *   índices únicos sobre columnas generadas).
 * - Efectivo esperado = apertura + movimientos de medios que afectan caja.
 * - Cierre con arqueo; si hay diferencia, la justificación es obligatoria.
 */
class CashSessionService
{
    public function __construct(
        private readonly PaymentMethodService $methods,
        private readonly EstablishmentAccess $access,
        private readonly Preferences $preferences,
    ) {}

    public function currentFor(User $user): ?CashSession
    {
        return CashSession::query()
            ->where('opened_by', $user->id)
            ->where('status', CashSession::OPEN)
            ->first();
    }

    /**
     * @param  array<string, int>|null  $counts  denominación => cantidad
     */
    public function open(User $user, CashRegister $register, string $openingAmount, ?array $counts = null, ?string $notes = null): CashSession
    {
        if (! $register->is_active) {
            throw ValidationException::withMessages(['cash_register_id' => 'La caja está desactivada.']);
        }

        if (! $this->access->allows($user, $register->establishment_id)) {
            throw ValidationException::withMessages(['cash_register_id' => 'No tienes acceso a la sucursal de esta caja.']);
        }

        $countRows = $counts !== null ? $this->countRows($counts) : null;
        $amount = $countRows !== null ? $this->sumCounts($countRows) : $this->money($openingAmount);

        if ($amount->isNegative()) {
            throw ValidationException::withMessages(['opening_amount' => 'El monto inicial no puede ser negativo.']);
        }

        try {
            return DB::transaction(function () use ($user, $register, $amount, $countRows, $notes): CashSession {
                CashRegister::query()->lockForUpdate()->findOrFail($register->id);

                if (CashSession::query()->where('cash_register_id', $register->id)->where('status', CashSession::OPEN)->exists()) {
                    throw ValidationException::withMessages(['cash_register_id' => "«{$register->name}» ya tiene un turno abierto."]);
                }

                if ($this->currentFor($user) !== null) {
                    throw ValidationException::withMessages(['cash_register_id' => 'Ya tienes un turno de caja abierto. Ciérralo antes de abrir otro.']);
                }

                $session = CashSession::create([
                    'cash_register_id' => $register->id,
                    'opened_by' => $user->id,
                    'opened_at' => now(),
                    'opening_amount' => (string) $amount,
                    'status' => CashSession::OPEN,
                    'notes' => $notes,
                ]);

                $this->storeCounts($session, 'apertura', $countRows ?? []);

                activity('caja')->performedOn($session)->causedBy($user)->event('opened')
                    ->withProperties(['caja' => $register->name, 'monto_inicial' => (string) $amount])
                    ->log("Turno {$session->code()} abierto en {$register->name}");

                return $session;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['cash_register_id' => 'La caja o tu usuario ya tienen un turno abierto.']);
        }
    }

    /**
     * Movimiento manual: ingreso, egreso o retiro de efectivo.
     */
    public function manualMovement(User $user, CashSession $session, CashMovementType $type, string $amount, string $concept): CashMovement
    {
        if (! $type->isManual()) {
            throw ValidationException::withMessages(['type' => 'Tipo de movimiento no permitido.']);
        }

        $value = $this->money($amount);

        if ($value->isLessThanOrEqualTo(0)) {
            throw ValidationException::withMessages(['amount' => 'El monto debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($user, $session, $type, $value, $concept): CashMovement {
            $locked = $this->lockOpen($session);

            if ($type->isOutgoing() && ! $this->preferences->boolean('cash_allow_overdraw')
                && $value->isGreaterThan($this->expectedCash($locked))) {
                throw ValidationException::withMessages(['amount' => 'No hay suficiente efectivo en caja: disponible S/ '.$this->expectedCash($locked).'.']);
            }

            $movement = $this->record($locked, $type, $this->methods->cash(), $type->isOutgoing() ? $value->negated() : $value, $concept, $user);

            activity('caja')->performedOn($locked)->causedBy($user)->event('movement')
                ->withProperties(['tipo' => $type->value, 'monto' => (string) $value])
                ->log("{$type->label()} en {$locked->code()}: {$concept}");

            return $movement;
        });
    }

    /**
     * Registra un movimiento ligado a una venta o cobro. Debe llamarse dentro
     * de la transacción del llamador.
     */
    public function record(
        CashSession $session,
        CashMovementType $type,
        PaymentMethod $method,
        BigDecimal $signedAmount,
        string $concept,
        ?User $user,
        ?Model $source = null,
    ): CashMovement {
        return CashMovement::create([
            'cash_session_id' => $session->id,
            'type' => $type,
            'payment_method_id' => $method->id,
            'amount' => (string) $signedAmount->toScale(2, RoundingMode::HalfUp),
            'concept' => mb_substr($concept, 0, 255),
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'user_id' => $user?->id,
        ]);
    }

    /**
     * Bloquea la sesión y verifica que siga abierta.
     */
    public function lockOpen(CashSession $session): CashSession
    {
        $locked = CashSession::query()->lockForUpdate()->findOrFail($session->id);

        if (! $locked->isOpen()) {
            throw ValidationException::withMessages(['cash_session' => "El turno {$locked->code()} ya está cerrado."]);
        }

        return $locked;
    }

    public function expectedCash(CashSession $session): string
    {
        $movements = (string) (CashMovement::query()
            ->where('cash_session_id', $session->id)
            ->whereIn('payment_method_id', PaymentMethod::query()->where('affects_cash', true)->select('id'))
            ->sum('amount') ?: '0');

        return (string) BigDecimal::of($session->opening_amount)->plus($movements)->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * Totales por medio de pago y por tipo de movimiento.
     *
     * @return array{by_method: list<array{method: string, affects_cash: bool, total: string}>, by_type: list<array{type: string, label: string, total: string}>, expected_cash: string}
     */
    public function summary(CashSession $session): array
    {
        $byMethod = CashMovement::query()
            ->where('cash_session_id', $session->id)
            ->selectRaw('payment_method_id, sum(amount) as total')
            ->groupBy('payment_method_id')
            ->pluck('total', 'payment_method_id');

        $methods = PaymentMethod::query()->whereIn('id', $byMethod->keys())->orderBy('sort')->get();

        $byType = CashMovement::query()
            ->where('cash_session_id', $session->id)
            ->selectRaw('type, sum(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return [
            'by_method' => array_values($methods->map(fn (PaymentMethod $m) => [
                'method' => $m->name,
                'affects_cash' => $m->affects_cash,
                'total' => (string) BigDecimal::of((string) $byMethod->get($m->id))->toScale(2, RoundingMode::HalfUp),
            ])->all()),
            'by_type' => array_values(collect(CashMovementType::cases())
                ->filter(fn (CashMovementType $t) => $byType->has($t->value))
                ->map(fn (CashMovementType $t) => [
                    'type' => $t->value,
                    'label' => $t->label(),
                    'total' => (string) BigDecimal::of((string) $byType->get($t->value))->toScale(2, RoundingMode::HalfUp),
                ])->all()),
            'expected_cash' => $this->expectedCash($session),
        ];
    }

    /**
     * @param  array<string, int>|null  $counts  denominación => cantidad (arqueo)
     */
    public function close(User $user, CashSession $session, ?string $countedAmount, ?array $counts, ?string $reason, ?string $notes = null): CashSession
    {
        $countRows = $counts !== null ? $this->countRows($counts) : null;

        if ($countRows === null && $countedAmount === null) {
            throw ValidationException::withMessages(['counted_cash' => 'Indica el efectivo contado o el arqueo por denominación.']);
        }

        $counted = $countRows !== null ? $this->sumCounts($countRows) : $this->money((string) $countedAmount);

        if ($counted->isNegative()) {
            throw ValidationException::withMessages(['counted_cash' => 'El efectivo contado no puede ser negativo.']);
        }

        return DB::transaction(function () use ($user, $session, $counted, $countRows, $reason, $notes): CashSession {
            $locked = $this->lockOpen($session);
            $expected = BigDecimal::of($this->expectedCash($locked));
            $difference = $counted->minus($expected);

            $tolerance = BigDecimal::of($this->preferences->string('cash_difference_tolerance'));

            if ($difference->abs()->isGreaterThan($tolerance) && blank($reason)) {
                throw ValidationException::withMessages(['difference_reason' => 'Hay una diferencia de S/ '.$difference.'. Explica el motivo para cerrar.']);
            }

            $this->storeCounts($locked, 'cierre', $countRows ?? []);

            $locked->update([
                'status' => CashSession::CLOSED,
                'closed_by' => $user->id,
                'closed_at' => now(),
                'expected_cash' => (string) $expected,
                'counted_cash' => (string) $counted,
                'difference' => (string) $difference,
                'difference_reason' => $difference->isZero() || blank($reason) ? null : $reason,
                'notes' => $notes ?? $locked->notes,
            ]);

            activity('caja')->performedOn($locked)->causedBy($user)->event('closed')
                ->withProperties(['esperado' => (string) $expected, 'contado' => (string) $counted, 'diferencia' => (string) $difference])
                ->log("Turno {$locked->code()} cerrado");

            return $locked;
        });
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{denomination: string, quantity: int, subtotal: string}>
     */
    private function countRows(array $counts): array
    {
        $rows = [];

        foreach ($counts as $denomination => $quantity) {
            $key = (string) BigDecimal::of((string) $denomination)->toScale(2, RoundingMode::HalfUp);

            if (! in_array($key, $this->preferences->list('cash_denominations'), true)) {
                throw ValidationException::withMessages(['counts' => "Denominación no válida: {$denomination}."]);
            }

            if ($quantity < 0) {
                throw ValidationException::withMessages(['counts' => 'Las cantidades del arqueo no pueden ser negativas.']);
            }

            if ($quantity > 0) {
                $rows[] = [
                    'denomination' => $key,
                    'quantity' => $quantity,
                    'subtotal' => (string) BigDecimal::of($key)->multipliedBy($quantity)->toScale(2),
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  list<array{denomination: string, quantity: int, subtotal: string}>  $rows
     */
    private function sumCounts(array $rows): BigDecimal
    {
        return array_reduce($rows, fn (BigDecimal $carry, array $row) => $carry->plus($row['subtotal']), BigDecimal::zero()->toScale(2));
    }

    /**
     * @param  list<array{denomination: string, quantity: int, subtotal: string}>  $rows
     */
    private function storeCounts(CashSession $session, string $stage, array $rows): void
    {
        foreach ($rows as $row) {
            CashCount::create($row + ['cash_session_id' => $session->id, 'stage' => $stage]);
        }
    }

    private function money(string $value): BigDecimal
    {
        return BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp);
    }
}
