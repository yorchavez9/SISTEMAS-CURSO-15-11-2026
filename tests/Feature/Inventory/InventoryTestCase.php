<?php

namespace Tests\Feature\Inventory;

use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Unit;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\WarehouseService;
use App\Models\User;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class InventoryTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Company $company;

    protected Warehouse $main;

    protected Warehouse $secondary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
        $this->admin = $this->companyUser();
        $this->company = Company::query()->findOrFail($this->admin->default_company_id);

        [$this->main, $this->secondary] = $this->inContext(function () {
            $main = Establishment::create(['cod_local' => '0000', 'name' => 'Principal', 'address' => 'X']);
            $north = Establishment::create(['cod_local' => '0001', 'name' => 'Norte', 'address' => 'Y']);
            $service = app(WarehouseService::class);

            return [$service->ensureDefaultFor($main), $service->ensureDefaultFor($north)];
        });
    }

    protected function inContext(callable $callback): mixed
    {
        return app(CompanyContext::class)->run($this->company, $callback);
    }

    protected function product(string $code = 'P-1', bool $tracksStock = true): Product
    {
        return $this->inContext(fn () => Product::create([
            'code' => $code,
            'name' => "Producto {$code}",
            'unit_id' => Unit::query()->where('sunat_code', 'NIU')->value('id'),
            'igv_affectation' => IgvAffectation::Taxed,
            'sale_price' => '10',
            'tracks_stock' => $tracksStock,
            'type' => $tracksStock ? 'bien' : 'servicio',
        ]));
    }

    protected function stock(Warehouse $warehouse, Product $product): ?ProductStock
    {
        return $this->inContext(fn () => ProductStock::query()->where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->first());
    }

    /**
     * Invariante del kardex: suma de movimientos = stock y el último saldo
     * coincide con el stock.
     */
    protected function assertKardexMatchesStock(Warehouse $warehouse, Product $product): void
    {
        $this->inContext(function () use ($warehouse, $product) {
            $movements = StockMovement::query()->where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->orderBy('id')->get();
            $stock = ProductStock::query()->where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->firstOrFail();

            $this->assertEqualsWithDelta((float) $stock->quantity, $movements->sum(fn ($m) => (float) $m->quantity), 0.00001);
            $this->assertSame($stock->quantity, $movements->last()?->balance_quantity);
        });
    }
}
