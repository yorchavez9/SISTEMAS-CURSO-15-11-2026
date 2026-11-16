<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\StockTransferItem;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\TransferService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreTransferRequest;
use App\Http\Support\ListQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Inventario › Transferencias entre almacenes. */
class TransferController extends Controller
{
    public function __construct(private readonly TransferService $transfers) {}

    public function index(Request $request): Response
    {
        $query = ListQuery::from($request, ['number'], 'number', 'desc', ['status']);

        $transfers = StockTransfer::query()
            ->with(['fromWarehouse:id,name', 'toWarehouse:id,name', 'creator:id,name'])
            ->withCount('items')
            ->when($query->filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($query->search, fn (Builder $q) => $q->where('notes', 'like', $query->likePattern()))
            ->orderBy('number', $query->direction)
            ->paginate($query->perPage)
            ->withQueryString()
            ->through(fn (StockTransfer $t) => [
                'id' => $t->id,
                'code' => $t->code(),
                'from' => $t->fromWarehouse?->name,
                'to' => $t->toWarehouse?->name,
                'status' => $t->status,
                'items_count' => (int) $t->getAttribute('items_count'),
                'creator' => $t->creator?->name,
                'created_at' => $t->created_at?->toIso8601String(),
            ]);

        return Inertia::render('inventory/transfers/index', ['transfers' => $transfers, 'query' => $query->toArray()]);
    }

    public function create(): Response
    {
        return Inertia::render('inventory/transfers/create', [
            'warehouses' => array_values(Warehouse::query()->with('establishment:id,cod_local')->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Warehouse $w) => ['id' => $w->id, 'label' => "{$w->name} ({$w->establishment?->cod_local})"])->all()),
        ]);
    }

    public function store(StoreTransferRequest $request): RedirectResponse
    {
        $transfer = $this->transfers->create(
            $this->user($request),
            Warehouse::query()->findOrFail($request->integer('from_warehouse_id')),
            Warehouse::query()->findOrFail($request->integer('to_warehouse_id')),
            $request->filled('notes') ? $request->string('notes')->trim()->toString() : null,
            $request->items(),
            $request->boolean('send_now'),
        );

        $this->toast($request->boolean('send_now')
            ? "Transferencia {$transfer->code()} enviada. Confírmala al recibirla en destino."
            : "Transferencia {$transfer->code()} guardada como borrador.");

        return to_route('inventory.transfers.show', $transfer->id);
    }

    public function show(int $transfer): Response
    {
        $model = StockTransfer::query()
            ->with(['fromWarehouse:id,name', 'toWarehouse:id,name', 'creator:id,name', 'items.product:id,code,name'])
            ->findOrFail($transfer);

        return Inertia::render('inventory/transfers/show', [
            'transfer' => [
                'id' => $model->id,
                'code' => $model->code(),
                'from' => $model->fromWarehouse?->name,
                'to' => $model->toWarehouse?->name,
                'status' => $model->status,
                'notes' => $model->notes,
                'creator' => $model->creator?->name,
                'created_at' => $model->created_at?->toIso8601String(),
                'sent_at' => $model->sent_at?->toIso8601String(),
                'received_at' => $model->received_at?->toIso8601String(),
                'items' => $model->items->map(fn (StockTransferItem $i) => [
                    'id' => $i->id,
                    'code' => $i->product?->code,
                    'name' => $i->product?->name,
                    'quantity' => $i->quantity,
                    'unit_cost' => $i->unit_cost,
                ]),
            ],
        ]);
    }

    public function send(Request $request, int $transfer): RedirectResponse
    {
        return $this->transition($request, $transfer, fn (User $u, StockTransfer $t) => $this->transfers->send($u, $t), 'enviada');
    }

    public function receive(Request $request, int $transfer): RedirectResponse
    {
        return $this->transition($request, $transfer, fn (User $u, StockTransfer $t) => $this->transfers->receive($u, $t), 'recibida');
    }

    public function cancel(Request $request, int $transfer): RedirectResponse
    {
        return $this->transition($request, $transfer, fn (User $u, StockTransfer $t) => $this->transfers->cancel($u, $t), 'anulada');
    }

    /**
     * @param  callable(User, StockTransfer): void  $action
     */
    private function transition(Request $request, int $transfer, callable $action, string $label): RedirectResponse
    {
        abort_unless($request->user()?->can('inventory.transfer'), 403);
        $model = StockTransfer::query()->findOrFail($transfer);
        $action($this->user($request), $model);
        $this->toast("Transferencia {$model->code()} {$label}.");

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
