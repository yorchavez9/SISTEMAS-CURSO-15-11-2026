<?php

namespace Database\Seeders;

use App\Domain\Cash\Services\CashRegisterService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Enums\AdjustmentKind;
use App\Domain\Inventory\Models\InventoryAdjustment;
use App\Domain\Inventory\Services\AdjustmentService;
use App\Domain\Inventory\Services\WarehouseService;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Inventario de demostración: almacén por sucursal e inventario inicial
 * aprobado de los productos demo. Idempotente. Solo desarrollo.
 */
class DemoInventorySeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoInventorySeeder no se ejecuta en producción.');
        }

        $company = Company::query()->where('ruc', '20131312955')->first();
        $admin = User::query()->where('email', 'admin@demo.test')->first();

        if ($company === null || $admin === null) {
            return;
        }

        app(CompanyContext::class)->run($company, function () use ($company, $admin): void {
            // Sin sucursales (no se sincronizó con la API): una local para la demo.
            if (! Establishment::query()->exists()) {
                $main = Establishment::create(['cod_local' => '0000', 'name' => 'Principal', 'address' => 'AV. PRINCIPAL 123', 'is_main' => true, 'is_default' => true]);
                $company->forceFill(['default_establishment_id' => $main->id])->save();
            }

            $warehouses = app(WarehouseService::class);
            $registers = app(CashRegisterService::class);
            Establishment::query()->where('is_active', true)->get()->each(function (Establishment $e) use ($warehouses, $registers): void {
                $warehouses->ensureDefaultFor($e);
                $registers->ensureDefaultFor($e);
            });

            if (InventoryAdjustment::query()->exists()) {
                return;
            }

            $establishment = Establishment::query()
                ->orderByRaw('id = ? desc', [(int) $company->default_establishment_id])
                ->firstOrFail();
            $warehouse = $warehouses->ensureDefaultFor($establishment);

            $quantities = ['LAP-001' => ['12', '1800.00'], 'ACC-001' => ['40', '35.00'], 'ACC-002' => ['500', '0.10']];
            $items = array_values(Product::query()->whereIn('code', array_keys($quantities))->get()
                ->map(fn (Product $p): array => ['product_id' => $p->id, 'quantity' => $quantities[$p->code][0], 'unit_cost' => (string) $quantities[$p->code][1]])
                ->all());

            if ($items !== []) {
                app(AdjustmentService::class)->create($admin, $warehouse, AdjustmentKind::Entry, 'inventario_inicial', 'Inventario inicial de demostración', $items, approveNow: true);
            }
        });
    }
}
