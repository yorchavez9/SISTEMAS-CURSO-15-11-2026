<?php

namespace Tests\Feature\Inventory;

use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Models\InventoryAdjustment;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\WarehouseService;
use App\Domain\Security\CompanyRoleService;
use App\Domain\Security\SystemRole;

class AdjustmentAndTransferTest extends InventoryTestCase
{
    private function entry(string $productCode = 'P-1', string $qty = '10', bool $approve = true): InventoryAdjustment
    {
        $product = $this->inContext(fn () => Product::query()->where('code', $productCode)->first()) ?? $this->product($productCode);

        $this->actingAs($this->admin)->post(route('inventory.adjustments.store'), [
            'warehouse_id' => $this->main->id,
            'kind' => 'entrada',
            'reason' => 'inventario_inicial',
            'approve_now' => $approve,
            'items' => [['product_id' => $product->id, 'quantity' => $qty, 'unit_cost' => '4.50']],
        ])->assertSessionHasNoErrors();

        return $this->inContext(fn () => InventoryAdjustment::query()->latest('id')->firstOrFail());
    }

    public function test_draft_adjustments_do_not_move_stock_until_approved()
    {
        $adjustment = $this->entry(approve: false);
        $product = $this->inContext(fn () => Product::query()->firstOrFail());

        $this->assertSame('borrador', $adjustment->status);
        $this->assertNull($this->stock($this->main, $product));

        $this->actingAs($this->admin)->post(route('inventory.adjustments.approve', $adjustment->id))->assertSessionHasNoErrors();
        $this->assertSame('10.0000', $this->stock($this->main, $product)?->quantity);
        $this->assertSame('4.500000', $this->stock($this->main, $product)?->avg_cost);

        // No se aprueba dos veces.
        $this->actingAs($this->admin)->post(route('inventory.adjustments.approve', $adjustment->id))->assertSessionHasErrors('adjustment');
        $this->assertSame('10.0000', $this->stock($this->main, $product)?->quantity);
    }

    public function test_physical_count_moves_only_the_difference()
    {
        $this->entry();
        $product = $this->inContext(fn () => Product::query()->firstOrFail());

        $this->actingAs($this->admin)->post(route('inventory.adjustments.store'), [
            'warehouse_id' => $this->main->id,
            'kind' => 'conteo',
            'reason' => 'conteo',
            'approve_now' => true,
            'items' => [['product_id' => $product->id, 'quantity' => '7']],
        ])->assertSessionHasNoErrors();

        $item = $this->inContext(fn () => InventoryAdjustment::query()->latest('id')->firstOrFail()->items()->firstOrFail());
        $this->assertSame('10.0000', $item->system_quantity);
        $this->assertSame('-3.0000', $item->difference);
        $this->assertSame('7.0000', $this->stock($this->main, $product)?->quantity);
        $this->assertKardexMatchesStock($this->main, $product);
    }

    public function test_adjust_without_approve_permission_stays_as_draft()
    {
        $role = app(CompanyRoleService::class)->create($this->company, 'Almacenero', ['inventory.view', 'inventory.adjust']);
        $clerk = $this->companyUser(SystemRole::Seller, $this->company);
        app(CompanyContext::class)->run($this->company, fn () => $clerk->syncRoles([$role]));
        $product = $this->product();

        $this->actingAs($clerk)->post(route('inventory.adjustments.store'), [
            'warehouse_id' => $this->main->id, 'kind' => 'salida', 'reason' => 'merma', 'approve_now' => true,
            'items' => [['product_id' => $product->id, 'quantity' => '1']],
        ])->assertSessionHasNoErrors();

        $adjustment = $this->inContext(fn () => InventoryAdjustment::query()->firstOrFail());
        $this->assertSame('borrador', $adjustment->status);
        $this->actingAs($clerk)->post(route('inventory.adjustments.approve', $adjustment->id))->assertForbidden();
    }

    public function test_sellers_cannot_adjust_inventory()
    {
        $seller = $this->companyUser(SystemRole::Seller, $this->company);

        $this->actingAs($seller)->get(route('inventory.stock.index'))->assertOk();
        $this->actingAs($seller)->post(route('inventory.adjustments.store'), [])->assertForbidden();
    }

    public function test_transfer_moves_stock_between_warehouses_keeping_the_cost()
    {
        $this->entry();
        $product = $this->inContext(fn () => Product::query()->firstOrFail());

        $this->actingAs($this->admin)->post(route('inventory.transfers.store'), [
            'from_warehouse_id' => $this->main->id,
            'to_warehouse_id' => $this->secondary->id,
            'send_now' => true,
            'items' => [['product_id' => $product->id, 'quantity' => '4']],
        ])->assertSessionHasNoErrors();

        $transfer = $this->inContext(fn () => StockTransfer::query()->firstOrFail());
        $this->assertSame('enviada', $transfer->status);
        $this->assertSame('6.0000', $this->stock($this->main, $product)?->quantity);
        $this->assertNull($this->stock($this->secondary, $product)); // en tránsito

        $this->actingAs($this->admin)->post(route('inventory.transfers.receive', $transfer->id))->assertSessionHasNoErrors();
        $this->assertSame('4.0000', $this->stock($this->secondary, $product)?->quantity);
        $this->assertSame('4.500000', $this->stock($this->secondary, $product)?->avg_cost);
        $this->assertKardexMatchesStock($this->main, $product);
        $this->assertKardexMatchesStock($this->secondary, $product);
    }

    public function test_cancelling_a_sent_transfer_returns_the_stock()
    {
        $this->entry();
        $product = $this->inContext(fn () => Product::query()->firstOrFail());

        $this->actingAs($this->admin)->post(route('inventory.transfers.store'), [
            'from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->secondary->id, 'send_now' => true,
            'items' => [['product_id' => $product->id, 'quantity' => '4']],
        ]);
        $transfer = $this->inContext(fn () => StockTransfer::query()->firstOrFail());

        $this->actingAs($this->admin)->post(route('inventory.transfers.cancel', $transfer->id))->assertSessionHasNoErrors();
        $this->assertSame('10.0000', $this->stock($this->main, $product)?->quantity);
        $this->actingAs($this->admin)->post(route('inventory.transfers.receive', $transfer->id))->assertSessionHasErrors('transfer');
    }

    public function test_transfers_validate_warehouses_and_stock()
    {
        $product = $this->product();

        $this->actingAs($this->admin)->post(route('inventory.transfers.store'), [
            'from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->main->id,
            'items' => [['product_id' => $product->id, 'quantity' => '1']],
        ])->assertSessionHasErrors('to_warehouse_id');

        $this->actingAs($this->admin)->post(route('inventory.transfers.store'), [
            'from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->secondary->id, 'send_now' => true,
            'items' => [['product_id' => $product->id, 'quantity' => '1']],
        ])->assertSessionHasErrors('items');

        // Todo o nada: ni la transferencia quedó registrada.
        $this->assertSame(0, $this->inContext(fn () => StockTransfer::query()->count()));
    }

    public function test_warehouse_rules_protect_stock()
    {
        $this->entry();
        $product = $this->inContext(fn () => Product::query()->firstOrFail());

        $this->actingAs($this->admin)->delete(route('inventory.warehouses.destroy', $this->main->id))->assertSessionHasErrors('warehouse');
        $this->actingAs($this->admin)->delete(route('products.destroy', $product->id))->assertSessionHasErrors('product');

        $extra = $this->inContext(fn () => Warehouse::create(['establishment_id' => $this->main->establishment_id, 'name' => 'Depósito']));
        $this->actingAs($this->admin)->delete(route('inventory.warehouses.destroy', $extra->id))->assertSessionHasNoErrors();
        $this->assertSoftDeleted('warehouses', ['id' => $extra->id]);
    }

    public function test_each_establishment_gets_one_default_warehouse()
    {
        $this->inContext(function () {
            $establishment = Establishment::create(['cod_local' => '0002', 'name' => 'Sur', 'address' => 'Z']);
            $first = app(WarehouseService::class)->ensureDefaultFor($establishment);
            $second = app(WarehouseService::class)->ensureDefaultFor($establishment);

            $this->assertSame($first->id, $second->id);
            $this->assertSame('Almacén Sur', $first->name);
            $this->assertSame(1, Warehouse::query()->where('establishment_id', $establishment->id)->count());
        });
    }

    public function test_warehouses_and_documents_of_other_companies_are_not_reachable()
    {
        $this->entry();
        $adjustment = $this->inContext(fn () => InventoryAdjustment::query()->firstOrFail());

        $other = $this->companyUser();
        $otherCompany = Company::query()->findOrFail($other->default_company_id);
        $foreignWarehouse = app(CompanyContext::class)->run($otherCompany, function () {
            $e = Establishment::create(['cod_local' => '0000', 'name' => 'Ajena', 'address' => 'X']);

            return app(WarehouseService::class)->ensureDefaultFor($e);
        });

        $this->actingAs($other)->get(route('inventory.adjustments.show', $adjustment->id))->assertNotFound();
        $this->actingAs($other)->post(route('inventory.adjustments.approve', $adjustment->id))->assertNotFound();

        $product = $this->inContext(fn () => Product::query()->firstOrFail());
        $this->actingAs($this->admin)->post(route('inventory.adjustments.store'), [
            'warehouse_id' => $foreignWarehouse->id, 'kind' => 'entrada', 'reason' => 'compra',
            'items' => [['product_id' => $product->id, 'quantity' => '1']],
        ])->assertSessionHasErrors('warehouse_id');
    }
}
