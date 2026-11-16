<?php

namespace App\Domain\Sales\Services;

use App\Domain\Cash\Models\CashMovement;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Sales\Enums\PaymentMethodKind;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Medios de pago de la empresa del contexto, administrables desde
 * Configuración. Los iniciales se crean la primera vez que se necesitan;
 * después la empresa los cambia libremente. Siempre debe quedar al menos un
 * medio de tipo efectivo activo (la caja lo usa para sus movimientos).
 */
class PaymentMethodService
{
    /**
     * Medios iniciales sugeridos (editables).
     *
     * @var list<array{name: string, kind: PaymentMethodKind, affects_cash: bool, requires_reference: bool}>
     */
    private const INITIAL = [
        ['name' => 'Efectivo', 'kind' => PaymentMethodKind::Cash, 'affects_cash' => true, 'requires_reference' => false],
        ['name' => 'Tarjeta de débito', 'kind' => PaymentMethodKind::Card, 'affects_cash' => false, 'requires_reference' => false],
        ['name' => 'Tarjeta de crédito', 'kind' => PaymentMethodKind::Card, 'affects_cash' => false, 'requires_reference' => false],
        ['name' => 'Yape', 'kind' => PaymentMethodKind::Wallet, 'affects_cash' => false, 'requires_reference' => false],
        ['name' => 'Plin', 'kind' => PaymentMethodKind::Wallet, 'affects_cash' => false, 'requires_reference' => false],
        ['name' => 'Transferencia bancaria', 'kind' => PaymentMethodKind::Transfer, 'affects_cash' => false, 'requires_reference' => true],
    ];

    public function __construct(private readonly CompanyContext $context) {}

    public function ensureDefaults(): void
    {
        if (PaymentMethod::query()->exists()) {
            return;
        }

        foreach (self::INITIAL as $sort => $method) {
            PaymentMethod::create($method + ['sort' => $sort, 'is_active' => true]);
        }
    }

    /**
     * @return Collection<int, PaymentMethod>
     */
    public function all(): Collection
    {
        $this->ensureDefaults();

        return PaymentMethod::query()->orderBy('sort')->orderBy('id')->get();
    }

    /**
     * @return Collection<int, PaymentMethod>
     */
    public function active(): Collection
    {
        return $this->all()->where('is_active', true)->values();
    }

    /**
     * Medio de efectivo para los movimientos manuales de caja.
     */
    public function cash(): PaymentMethod
    {
        $this->ensureDefaults();

        return PaymentMethod::query()->where('kind', PaymentMethodKind::Cash)
            ->orderByDesc('is_active')->orderBy('sort')->orderBy('id')
            ->firstOrFail();
    }

    public function inUse(PaymentMethod $method): bool
    {
        return Payment::query()->where('payment_method_id', $method->id)->exists()
            || CashMovement::query()->where('payment_method_id', $method->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name: string, kind: PaymentMethodKind, affects_cash: bool, requires_reference: bool, is_active: bool, sort: int}
     */
    public function validate(array $input, ?PaymentMethod $method): array
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:60', Rule::unique('payment_methods', 'name')
                ->where('company_id', $this->context->id())->ignore($method?->id)],
            'kind' => ['required', Rule::enum(PaymentMethodKind::class)],
            'affects_cash' => ['boolean'],
            'requires_reference' => ['boolean'],
            'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [], ['name' => 'nombre', 'kind' => 'tipo', 'sort' => 'orden'])->validate();

        return [
            'name' => trim((string) $data['name']),
            'kind' => PaymentMethodKind::from((string) $data['kind']),
            'affects_cash' => (bool) ($data['affects_cash'] ?? false),
            'requires_reference' => (bool) ($data['requires_reference'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort' => isset($data['sort']) ? (int) $data['sort'] : (int) PaymentMethod::query()->max('sort') + 1,
        ];
    }

    /**
     * @param  array{name: string, kind: PaymentMethodKind, affects_cash: bool, requires_reference: bool, is_active: bool, sort: int}  $data
     */
    public function save(User $user, ?PaymentMethod $method, array $data): PaymentMethod
    {
        $this->ensureDefaults();

        return DB::transaction(function () use ($user, $method, $data): PaymentMethod {
            if ($method !== null && $this->inUse($method) && $method->kind !== $data['kind']) {
                throw ValidationException::withMessages(['kind' => 'El medio ya tiene pagos registrados: no se puede cambiar su tipo.']);
            }

            $method ??= new PaymentMethod;
            $method->fill($data)->save();
            $this->guardActiveCash();

            activity('configuracion')->performedOn($method)->causedBy($user)
                ->event($method->wasRecentlyCreated ? 'created' : 'updated')
                ->withProperties($method->getChanges())
                ->log(($method->wasRecentlyCreated ? 'Medio de pago creado: ' : 'Medio de pago actualizado: ').$method->name);

            return $method;
        });
    }

    public function delete(User $user, PaymentMethod $method): void
    {
        if ($this->inUse($method)) {
            throw ValidationException::withMessages(['method' => "«{$method->name}» ya tiene pagos registrados: desactívalo en lugar de eliminarlo."]);
        }

        DB::transaction(function () use ($user, $method): void {
            $method->delete();
            $this->guardActiveCash();

            activity('configuracion')->performedOn($method)->causedBy($user)->event('deleted')
                ->log("Medio de pago eliminado: {$method->name}");
        });
    }

    private function guardActiveCash(): void
    {
        if (! PaymentMethod::query()->where('kind', PaymentMethodKind::Cash)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['is_active' => 'Debe quedar al menos un medio de tipo efectivo activo: la caja lo necesita.']);
        }
    }
}
