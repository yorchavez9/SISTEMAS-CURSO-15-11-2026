<?php

namespace App\Http\Controllers\Cash;

use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Cash\Models\CashCount;
use App\Domain\Cash\Models\CashMovement;
use App\Domain\Cash\Models\CashRegister;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Sales\Models\Sale;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Caja (pantalla 14): apertura, movimientos manuales, arqueo y cierre.
 * Sin `cash.view.all` cada usuario ve solo sus turnos.
 */
class CashController extends Controller
{
    public function __construct(
        private readonly CashSessionService $cash,
        private readonly Preferences $preferences,
    ) {}

    public function index(Request $request, EstablishmentAccess $access): Response
    {
        $user = $this->user($request);
        $this->authorizeAccess($user);
        $query = ListQuery::from($request, ['opened_at'], 'opened_at', 'desc', ['status']);
        $current = $this->cash->currentFor($user)?->load('register:id,name');

        $sessions = $this->visible($user)
            ->with(['register:id,name', 'opener:id,name', 'closer:id,name'])
            ->when(in_array($query->filters['status'] ?? null, [CashSession::OPEN, CashSession::CLOSED], true), fn (Builder $q) => $q->where('status', $query->filters['status']))
            ->orderBy('opened_at', $query->direction)
            ->orderBy('id', $query->direction)
            ->paginate($query->perPage)
            ->withQueryString()
            ->through(fn (CashSession $s) => [
                'id' => $s->id,
                'code' => $s->code(),
                'register' => $s->register?->name,
                'opener' => $s->opener?->name,
                'opened_at' => $s->opened_at->toIso8601String(),
                'closed_at' => $s->closed_at?->toIso8601String(),
                'opening_amount' => $s->opening_amount,
                'expected_cash' => $s->expected_cash,
                'counted_cash' => $s->counted_cash,
                'difference' => $s->difference,
                'status' => $s->status,
            ]);

        $registers = CashRegister::query()
            ->with('establishment:id,name')
            ->where('is_active', true)
            ->whereIn('establishment_id', $access->query($user)->select('id'))
            ->whereDoesntHave('openSession')
            ->orderBy('name')
            ->get();

        return Inertia::render('cash/index', [
            'current' => $current === null ? null : [
                'id' => $current->id,
                'code' => $current->code(),
                'register' => $current->register?->name,
                'opened_at' => $current->opened_at->toIso8601String(),
                'expected_cash' => $this->cash->expectedCash($current),
            ],
            'registers' => array_values($registers->map(fn (CashRegister $r) => [
                'id' => $r->id,
                'label' => $r->name.' · '.$r->establishment?->name,
            ])->all()),
            'denominations' => $this->preferences->list('cash_denominations'),
            'sessions' => $sessions,
            'query' => $query->toArray(),
            'can' => ['open' => $user->can('cash.open') && $current === null],
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('cash.open'), 403);

        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'opening_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'counts' => ['nullable', 'array'],
            'counts.*' => ['integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['cash_register_id' => 'caja', 'opening_amount' => 'monto inicial']);

        $register = CashRegister::query()->findOrFail((int) $data['cash_register_id']);
        $session = $this->cash->open(
            $this->user($request),
            $register,
            isset($data['opening_amount']) ? (string) $data['opening_amount'] : '0',
            $this->counts($data['counts'] ?? null),
            isset($data['notes']) ? trim((string) $data['notes']) : null,
        );

        $this->toast("Turno {$session->code()} abierto en {$register->name}.");

        return to_route('cash.sessions.show', $session->id);
    }

    public function show(Request $request, int $session): Response
    {
        $user = $this->user($request);
        $this->authorizeAccess($user);
        $model = $this->visible($user)
            ->with(['register.establishment:id,name', 'opener:id,name', 'closer:id,name', 'counts'])
            ->findOrFail($session);
        $own = $model->opened_by === $user->id;

        $movements = CashMovement::query()
            ->with(['method:id,name', 'user:id,name', 'source'])
            ->where('cash_session_id', $model->id)
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        return Inertia::render('cash/show', [
            'session' => [
                'id' => $model->id,
                'code' => $model->code(),
                'register' => $model->register?->name,
                'establishment' => $model->register?->establishment?->name,
                'opener' => $model->opener?->name,
                'opened_at' => $model->opened_at->toIso8601String(),
                'opening_amount' => $model->opening_amount,
                'closer' => $model->closer?->name,
                'closed_at' => $model->closed_at?->toIso8601String(),
                'expected_cash' => $model->expected_cash,
                'counted_cash' => $model->counted_cash,
                'difference' => $model->difference,
                'difference_reason' => $model->difference_reason,
                'notes' => $model->notes,
                'status' => $model->status,
                'counts' => $model->counts->map(fn (CashCount $c) => [
                    'stage' => $c->stage, 'denomination' => $c->denomination, 'quantity' => $c->quantity, 'subtotal' => $c->subtotal,
                ]),
            ],
            'summary' => $this->cash->summary($model),
            'movements' => $movements->map(fn (CashMovement $m) => [
                'id' => $m->id,
                'type' => $m->type->value,
                'type_label' => $m->type->label(),
                'method' => $m->method?->name,
                'amount' => $m->amount,
                'concept' => $m->concept,
                'user' => $m->user?->name,
                'created_at' => $m->created_at?->toIso8601String(),
                'sale_id' => $m->source instanceof Sale ? $m->source->id : null,
            ]),
            'manualTypes' => array_values(array_map(
                fn (CashMovementType $t) => ['value' => $t->value, 'label' => $t->label()],
                array_filter(CashMovementType::cases(), fn (CashMovementType $t) => $t->isManual()),
            )),
            'denominations' => $this->preferences->list('cash_denominations'),
            'can' => [
                'move' => $model->isOpen() && $user->can('cash.movements') && ($own || $user->can('cash.close.any')),
                'close' => $model->isOpen() && (($own && $user->can('cash.open')) || $user->can('cash.close.any')),
            ],
        ]);
    }

    public function movement(Request $request, int $session): RedirectResponse
    {
        $user = $this->user($request);
        $model = $this->visible($user)->findOrFail($session);
        abort_unless($user->can('cash.movements') && ($model->opened_by === $user->id || $user->can('cash.close.any')), 403);

        $manual = array_map(fn (CashMovementType $t) => $t->value, array_filter(CashMovementType::cases(), fn (CashMovementType $t) => $t->isManual()));
        $data = $request->validate([
            'type' => ['required', Rule::in($manual)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999', 'decimal:0,2'],
            'concept' => ['required', 'string', 'min:3', 'max:255'],
        ], [], ['type' => 'tipo', 'amount' => 'monto', 'concept' => 'concepto']);

        $type = CashMovementType::from((string) $data['type']);
        $this->cash->manualMovement($user, $model, $type, (string) $data['amount'], trim((string) $data['concept']));
        $this->toast("{$type->label()} registrado.");

        return back();
    }

    public function close(Request $request, int $session): RedirectResponse
    {
        $user = $this->user($request);
        $model = $this->visible($user)->findOrFail($session);
        abort_unless(($model->opened_by === $user->id && $user->can('cash.open')) || $user->can('cash.close.any'), 403);

        $data = $request->validate([
            'counted_cash' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'counts' => ['nullable', 'array'],
            'counts.*' => ['integer', 'min:0', 'max:100000'],
            'difference_reason' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['counted_cash' => 'efectivo contado', 'difference_reason' => 'motivo de la diferencia']);

        $closed = $this->cash->close(
            $user,
            $model,
            isset($data['counted_cash']) ? (string) $data['counted_cash'] : null,
            $this->counts($data['counts'] ?? null),
            isset($data['difference_reason']) ? trim((string) $data['difference_reason']) : null,
            isset($data['notes']) ? trim((string) $data['notes']) : null,
        );

        $this->toast("Turno {$closed->code()} cerrado. Diferencia: S/ {$closed->difference}.");

        return back();
    }

    private function authorizeAccess(User $user): void
    {
        abort_unless($user->canAny(['cash.open', 'cash.view.all', 'cash.close.any']), 403);
    }

    /**
     * @return Builder<CashSession>
     */
    private function visible(User $user): Builder
    {
        return CashSession::query()->when(
            ! $user->can('cash.view.all') && ! $user->can('cash.close.any'),
            fn (Builder $q) => $q->where('opened_by', $user->id),
        );
    }

    /**
     * @return array<string, int>|null
     */
    private function counts(mixed $counts): ?array
    {
        if (! is_array($counts) || $counts === []) {
            return null;
        }

        $result = [];
        foreach ($counts as $denomination => $quantity) {
            $result[(string) $denomination] = (int) $quantity;
        }

        return array_sum($result) > 0 ? $result : null;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
