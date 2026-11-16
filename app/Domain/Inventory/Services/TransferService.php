<?php

namespace App\Domain\Inventory\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Services\SequenceService;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\StockTransferItem;
use App\Domain\Inventory\Models\Warehouse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transferencias entre almacenes:
 * borrador → enviada (sale del origen) → recibida (entra al destino).
 * Anular una enviada devuelve el stock al origen.
 */
class TransferService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  list<array{product_id: int, quantity: string}>  $items
     */
    public function create(User $user, Warehouse $from, Warehouse $to, ?string $notes, array $items, bool $sendNow): StockTransfer
    {
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to_warehouse_id' => 'El almacén de destino debe ser distinto del de origen.']);
        }

        return DB::transaction(function () use ($user, $from, $to, $notes, $items, $sendNow): StockTransfer {
            $transfer = StockTransfer::create([
                'number' => app(SequenceService::class)->next('transferencia', fn () => StockTransfer::query()->max('number')),
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'notes' => $notes,
                'status' => 'borrador',
                'created_by' => $user->id,
            ]);

            foreach ($items as $item) {
                $transfer->items()->create($item);
            }

            activity('inventario')->performedOn($transfer)->causedBy($user)->event('created')
                ->withProperties(['origen' => $from->name, 'destino' => $to->name, 'items' => count($items)])
                ->log("Transferencia {$transfer->code()} registrada");

            if ($sendNow) {
                $this->send($user, $transfer);
            }

            return $transfer;
        });
    }

    public function send(User $user, StockTransfer $transfer): void
    {
        DB::transaction(function () use ($user, $transfer): void {
            $locked = $this->lock($transfer, 'borrador', 'Solo se envían transferencias en borrador.');
            $from = Warehouse::query()->findOrFail($locked->from_warehouse_id);

            foreach ($this->items($locked) as $item) {
                [$movement] = $this->inventory->move($from, MovementType::TransferOut, [
                    ['product' => $this->product($item), 'quantity' => $item->quantity],
                ], $locked, $user, "Hacia {$locked->toWarehouse?->name}");

                // El costo de salida viaja con la transferencia al destino.
                $item->update(['unit_cost' => $movement->unit_cost]);
            }

            $locked->update(['status' => 'enviada', 'sent_by' => $user->id, 'sent_at' => now()]);
            activity('inventario')->performedOn($locked)->causedBy($user)->event('sent')->log("Transferencia {$locked->code()} enviada");
        });
    }

    public function receive(User $user, StockTransfer $transfer): void
    {
        DB::transaction(function () use ($user, $transfer): void {
            $locked = $this->lock($transfer, 'enviada', 'Solo se reciben transferencias enviadas.');
            $to = Warehouse::query()->findOrFail($locked->to_warehouse_id);

            $this->inventory->move($to, MovementType::TransferIn, array_map(fn (StockTransferItem $item) => [
                'product' => $this->product($item),
                'quantity' => $item->quantity,
                'unit_cost' => $item->unit_cost,
            ], $this->items($locked)), $locked, $user, "Desde {$locked->fromWarehouse?->name}");

            $locked->update(['status' => 'recibida', 'received_by' => $user->id, 'received_at' => now()]);
            activity('inventario')->performedOn($locked)->causedBy($user)->event('received')->log("Transferencia {$locked->code()} recibida");
        });
    }

    public function cancel(User $user, StockTransfer $transfer): void
    {
        DB::transaction(function () use ($user, $transfer): void {
            $locked = StockTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if (! in_array($locked->status, ['borrador', 'enviada'], true)) {
                throw ValidationException::withMessages(['transfer' => 'Una transferencia recibida o anulada no se puede anular.']);
            }

            if ($locked->status === 'enviada') {
                $from = Warehouse::query()->findOrFail($locked->from_warehouse_id);
                $this->inventory->move($from, MovementType::TransferReturn, array_map(fn (StockTransferItem $item) => [
                    'product' => $this->product($item),
                    'quantity' => $item->quantity,
                    'unit_cost' => $item->unit_cost,
                ], $this->items($locked)), $locked, $user, 'Anulación de transferencia');
            }

            $locked->update(['status' => 'anulada']);
            activity('inventario')->performedOn($locked)->causedBy($user)->event('cancelled')->log("Transferencia {$locked->code()} anulada");
        });
    }

    private function lock(StockTransfer $transfer, string $expected, string $message): StockTransfer
    {
        $locked = StockTransfer::query()->with(['fromWarehouse', 'toWarehouse'])->lockForUpdate()->findOrFail($transfer->id);

        if ($locked->status !== $expected) {
            throw ValidationException::withMessages(['transfer' => $message]);
        }

        return $locked;
    }

    /**
     * @return list<StockTransferItem>
     */
    private function items(StockTransfer $transfer): array
    {
        return array_values($transfer->items()->with('product')->orderBy('product_id')->get()->all());
    }

    private function product(StockTransferItem $item): Product
    {
        /** @var Product */
        return $item->product;
    }
}
