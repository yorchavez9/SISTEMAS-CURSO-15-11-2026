<?php

namespace App\Domain\Company\Services;

use App\Domain\Cash\Models\CashRegister;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Cash\Services\CashRegisterService;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\WarehouseService;
use App\Domain\Sales\Models\Sale;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sucursales: la API tiene CRUD completo (#13–#18), así que el sistema
 * escribe primero en la API y después replica en MySQL.
 */
class EstablishmentService
{
    public function __construct(
        private readonly SunatApiClientFactory $factory,
        private readonly WarehouseService $warehouses,
        private readonly CashRegisterService $registers,
    ) {}

    /**
     * @param  array{name: string, cod_local: string, address: string, ubigeo: string, is_main: bool, phone: string|null, email: string|null}  $data
     */
    public function create(Company $company, User $user, array $data): Establishment
    {
        $remote = $this->call(fn () => $this->factory->configurationFor($company)->createBranch(
            $this->payload($data) + ['cod_local' => $data['cod_local']],
        ));

        return DB::transaction(function () use ($data, $remote, $user): Establishment {
            $establishment = Establishment::create($data + ['api_id' => $remote->apiId, 'synced_at' => now()]);
            $this->warehouses->ensureDefaultFor($establishment);
            $this->registers->ensureDefaultFor($establishment);

            activity('configuracion')->performedOn($establishment)->causedBy($user)->event('created')
                ->withProperties(['cod_local' => $establishment->cod_local])
                ->log('Sucursal creada');

            return $establishment;
        });
    }

    /**
     * @param  array{name: string, address: string, ubigeo: string, is_main: bool, phone: string|null, email: string|null}  $data
     */
    public function update(Company $company, User $user, Establishment $establishment, array $data): Establishment
    {
        if ($establishment->api_id !== null) {
            $this->call(fn () => $this->factory->configurationFor($company)->updateBranch($establishment->api_id, $this->payload($data)));
        }

        $establishment->update($data + ['synced_at' => $establishment->api_id !== null ? now() : $establishment->synced_at]);

        activity('configuracion')->performedOn($establishment)->causedBy($user)->event('updated')
            ->withProperties(['cod_local' => $establishment->cod_local])
            ->log('Sucursal actualizada');

        return $establishment;
    }

    public function delete(Company $company, User $user, Establishment $establishment): void
    {
        if ($company->default_establishment_id === $establishment->id) {
            throw ValidationException::withMessages(['establishment' => 'No se puede eliminar la sucursal predeterminada. Elige otra primero.']);
        }

        if (DocumentSeries::query()->where('establishment_id', $establishment->id)->exists()) {
            throw ValidationException::withMessages(['establishment' => 'La sucursal tiene series registradas. Desactívalas o elimínalas antes.']);
        }

        $warehouseIds = Warehouse::withTrashed()->where('establishment_id', $establishment->id)->pluck('id');

        if (StockMovement::query()->whereIn('warehouse_id', $warehouseIds)->exists()) {
            throw ValidationException::withMessages(['establishment' => 'La sucursal tiene movimientos de inventario: desactívala en lugar de eliminarla.']);
        }

        $registerIds = CashRegister::withTrashed()->where('establishment_id', $establishment->id)->pluck('id');

        if (Sale::query()->where('establishment_id', $establishment->id)->exists()
            || CashSession::query()->whereIn('cash_register_id', $registerIds)->exists()) {
            throw ValidationException::withMessages(['establishment' => 'La sucursal tiene ventas o turnos de caja: desactívala en lugar de eliminarla.']);
        }

        if ($establishment->api_id !== null) {
            $this->call(fn () => $this->factory->configurationFor($company)->deleteBranch($establishment->api_id));
        }

        DB::transaction(function () use ($establishment, $user, $warehouseIds, $registerIds): void {
            activity('configuracion')->performedOn($establishment)->causedBy($user)->event('deleted')
                ->withProperties(['cod_local' => $establishment->cod_local, 'nombre' => $establishment->name])
                ->log('Sucursal eliminada');

            // Almacenes sin movimientos: se eliminan con la sucursal.
            ProductStock::query()->whereIn('warehouse_id', $warehouseIds)->delete();
            Warehouse::withTrashed()->whereIn('id', $warehouseIds)->forceDelete();
            CashRegister::withTrashed()->whereIn('id', $registerIds)->forceDelete();
            $establishment->delete();
        });
    }

    public function setDefault(Company $company, User $user, Establishment $establishment): void
    {
        if (! $establishment->is_active) {
            throw ValidationException::withMessages(['establishment' => 'Solo una sucursal activa puede ser la predeterminada.']);
        }

        DB::transaction(function () use ($company, $user, $establishment): void {
            Establishment::query()->where('id', '!=', $establishment->id)->update(['is_default' => false]);
            $establishment->update(['is_default' => true]);
            $company->forceFill(['default_establishment_id' => $establishment->id])->save();

            activity('configuracion')->performedOn($establishment)->causedBy($user)->event('updated')
                ->log("Sucursal predeterminada: {$establishment->name}");
        });
    }

    /**
     * Cuerpo de POST/PUT /sucursales con los nombres de la colección.
     *
     * @param  array<string, mixed>  $data
     * @return array{nombre: string, direccion: string, ubigeo: string, es_principal: bool, telefono: string|null, email: string|null}
     */
    private function payload(array $data): array
    {
        return [
            'nombre' => (string) $data['name'],
            'direccion' => (string) $data['address'],
            'ubigeo' => (string) $data['ubigeo'],
            'es_principal' => (bool) $data['is_main'],
            'telefono' => isset($data['phone']) ? (string) $data['phone'] : null,
            'email' => isset($data['email']) ? (string) $data['email'] : null,
        ];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function call(callable $call): mixed
    {
        try {
            return $call();
        } catch (SunatApiException $e) {
            throw ValidationException::withMessages(['api' => 'API SUNAT: '.$e->getMessage()]);
        }
    }
}
