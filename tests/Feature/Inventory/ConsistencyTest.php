<?php

namespace Tests\Feature\Inventory;

use App\Domain\Company\Services\SequenceService;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Sales\Models\Sale;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Sales\SalesTestCase;

class ConsistencyTest extends SalesTestCase
{
    public function test_sequences_continue_from_existing_numbers_and_are_independent(): void
    {
        $product = $this->product('SEQ-1');
        $this->withStock($product, '10');
        $this->openSession();
        $first = $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
        $this->assertSame(1, $first->sale_number);

        // Datos previos al contador (numerados con el método anterior).
        DB::table('company_sequences')->delete();
        $this->inContext(fn () => Sale::query()->whereKey($first->id)->update(['sale_number' => 41]));

        $next = $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
        $this->assertSame(42, $next->sale_number, 'Arranca desde el máximo ya usado.');

        $this->inContext(function () {
            DB::transaction(function () {
                $sequences = app(SequenceService::class);
                $this->assertSame(1, $sequences->next('prueba', fn () => null));
                $this->assertSame(2, $sequences->next('prueba', fn () => null));
                $this->assertSame(43, $sequences->next('venta', fn () => 0));
            });
        });
    }

    public function test_inventory_verify_detects_stock_that_does_not_match_the_kardex(): void
    {
        $product = $this->product('INV-1');
        $this->withStock($product, '10');
        $this->openSession();
        $this->confirm($this->saleData($product, '3', ['payments' => $this->cashPayment('30.00')]));

        $this->artisan('inventory:verify')->expectsOutputToContain('Inventario consistente')->assertSuccessful();

        $this->inContext(fn () => ProductStock::query()->where('product_id', $product->id)->update(['quantity' => '8']));
        $this->artisan('inventory:verify')->expectsOutputToContain('INV-1')->assertFailed();
    }
}
