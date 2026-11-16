<?php

namespace App\Domain\Inventory\Services;

use App\Domain\Company\Models\Establishment;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Inventory\Models\Warehouse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Almacenes. Cada sucursal tiene exactamente un almacén predeterminado.
 */
class WarehouseService
{
    /**
     * Crea el almacén predeterminado de la sucursal si todavía no tiene uno.
     */
    public function ensureDefaultFor(Establishment $establishment): Warehouse
    {
        $default = Warehouse::query()->where('establishment_id', $establishment->id)->where('is_default', true)->first();

        if ($default !== null) {
            return $default;
        }

        $any = Warehouse::query()->where('establishment_id', $establishment->id)->where('is_active', true)->orderBy('id')->first();

        if ($any !== null) {
            $any->update(['is_default' => true]);

            return $any;
        }

        return Warehouse::create([
            'establishment_id' => $establishment->id,
            'name' => 'Almacén '.$establishment->name,
            'is_default' => true,
        ]);
    }

    /**
     * @param  array{establishment_id: int, name: string, is_active: bool}  $data
     */
    public function save(User $user, ?Warehouse $warehouse, array $data): Warehouse
    {
        return DB::transaction(function () use ($user, $warehouse, $data): Warehouse {
            if ($warehouse !== null && $warehouse->is_default && ! $data['is_active']) {
                throw ValidationException::withMessages(['is_active' => 'El almacén predeterminado no se puede desactivar. Elige otro primero.']);
            }

            if ($warehouse !== null && $warehouse->establishment_id !== $data['establishment_id'] && $this->hasStock($warehouse)) {
                throw ValidationException::withMessages(['establishment_id' => 'No se puede mover de sucursal un almacén con stock.']);
            }

            $warehouse ??= new Warehouse;
            $warehouse->fill($data)->save();

            activity('inventario')->performedOn($warehouse)->causedBy($user)
                ->event($warehouse->wasRecentlyCreated ? 'created' : 'updated')
                ->log(($warehouse->wasRecentlyCreated ? 'Almacén creado: ' : 'Almacén actualizado: ').$warehouse->name);

            return $warehouse;
        });
    }

    public function setDefault(User $user, Warehouse $warehouse): void
    {
        if (! $warehouse->is_active) {
            throw ValidationException::withMessages(['warehouse' => 'Solo un almacén activo puede ser el predeterminado.']);
        }

        DB::transaction(function () use ($user, $warehouse): void {
            Warehouse::query()->where('establishment_id', $warehouse->establishment_id)->update(['is_default' => false]);
            $warehouse->update(['is_default' => true]);

            activity('inventario')->performedOn($warehouse)->causedBy($user)->event('updated')
                ->log("Almacén predeterminado: {$warehouse->name}");
        });
    }

    public function delete(User $user, Warehouse $warehouse): void
    {
        if ($warehouse->is_default) {
            throw ValidationException::withMessages(['warehouse' => 'No se puede eliminar el almacén predeterminado.']);
        }

        if ($this->hasStock($warehouse)) {
            throw ValidationException::withMessages(['warehouse' => 'El almacén tiene stock. Transfiérelo o ajústalo a cero antes de eliminarlo.']);
        }

        activity('inventario')->performedOn($warehouse)->causedBy($user)->event('deleted')->log("Almacén eliminado: {$warehouse->name}");
        $warehouse->delete();
    }

    private function hasStock(Warehouse $warehouse): bool
    {
        return ProductStock::query()->where('warehouse_id', $warehouse->id)->where('quantity', '!=', 0)->exists();
    }
}
