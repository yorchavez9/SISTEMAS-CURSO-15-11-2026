<?php

namespace Tests\Feature\Sales;

use App\Domain\Cash\Models\CashSession;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Models\Sale;
use App\Domain\Security\SystemRole;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

class SalesHttpTest extends SalesTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function payload(int $productId, string $key, string $amount = '20.00'): array
    {
        return [
            'idempotency_key' => $key,
            'document_kind' => 'boleta',
            'customer_id' => $this->finalConsumer->id,
            'payment_condition' => 'contado',
            'items' => [['product_id' => $productId, 'quantity' => '2']],
            'payments' => [['payment_method_id' => $this->cashMethod()->id, 'amount' => $amount, 'received_amount' => '50']],
        ];
    }

    public function test_pos_page_renders_with_settings_and_session(): void
    {
        $this->openSession();

        $this->actingAs($this->admin)->get('/ventas/pos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sales/pos')
                ->where('settings.igv_rate', '18.0000')
                ->where('session.register', $this->register->name)
                ->where('warehouse.id', $this->main->id)
                ->has('paymentMethods', 6)
                ->where('finalConsumer.is_final_consumer', true));
    }

    public function test_store_sale_over_http_is_idempotent_and_flashes_result(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();
        $key = (string) Str::uuid();

        $this->actingAs($this->admin)->post('/ventas', $this->payload($product->id, $key))
            ->assertRedirect('/ventas/pos')
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/ventas', $this->payload($product->id, $key))->assertRedirect('/ventas/pos');

        $this->assertSame(1, $this->inContext(fn () => Sale::query()->count()));
        $this->assertSame('8.0000', $this->stock($this->main, $product)?->quantity);
    }

    public function test_validation_errors_come_back_to_the_pos(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();

        $this->actingAs($this->admin)->from('/ventas/pos')
            ->post('/ventas', $this->payload($product->id, (string) Str::uuid(), '5.00'))
            ->assertRedirect('/ventas/pos')
            ->assertSessionHasErrors('payments');
    }

    public function test_seller_sees_only_own_sales_and_cannot_void(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();
        $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
        $sale = $this->inContext(fn () => Sale::query()->firstOrFail());

        $seller = $this->companyUser(SystemRole::Seller, $this->company);

        $this->actingAs($seller)->get('/ventas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('sales/index')->has('sales.data', 0));
        $this->actingAs($seller)->get("/ventas/{$sale->id}")->assertNotFound();
        $this->actingAs($seller)->post("/ventas/{$sale->id}/anular", ['reason' => 'Prueba de permisos'])->assertForbidden();

        $this->actingAs($this->admin)->get("/ventas/{$sale->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('sales/show')->where('sale.code', 'V-000001')->where('can.void', true));
    }

    public function test_void_and_collect_over_http(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();
        $sale = $this->confirm($this->saleData($product, '2', [
            'customer_id' => $this->dniCustomer->id,
            'payment_condition' => PaymentCondition::Credit,
            'installments' => [['due_date' => now()->addDays(30)->toDateString(), 'amount' => '20.00']],
        ]));

        $this->actingAs($this->admin)->post("/ventas/{$sale->id}/cobros", [
            'payment_method_id' => $this->cashMethod()->id, 'amount' => '5.00',
        ])->assertSessionHasNoErrors();
        $this->assertSame('15.00', $this->inContext(fn () => Sale::query()->findOrFail($sale->id)->balance));

        $this->actingAs($this->admin)->post("/ventas/{$sale->id}/anular", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post("/ventas/{$sale->id}/anular", ['reason' => 'Error de digitación'])->assertSessionHasNoErrors();
        $this->assertSame('anulada', $this->inContext(fn () => Sale::query()->findOrFail($sale->id)->status->value));
    }

    public function test_cash_flow_over_http(): void
    {
        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);

        $this->actingAs($cashier)->get('/caja')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('cash/index')->where('current', null)->has('registers', 1));

        $this->actingAs($cashier)->post('/caja/abrir', ['cash_register_id' => $this->register->id, 'counts' => ['50' => 2]])
            ->assertSessionHasNoErrors();
        $session = $this->inContext(fn () => CashSession::query()->where('opened_by', $cashier->id)->firstOrFail());
        $this->assertSame('100.00', $session->opening_amount);

        $this->actingAs($cashier)->post("/caja/turnos/{$session->id}/movimientos", ['type' => 'egreso_manual', 'amount' => '10', 'concept' => 'Movilidad'])
            ->assertSessionHasNoErrors();
        $this->actingAs($cashier)->post("/caja/turnos/{$session->id}/movimientos", ['type' => 'ingreso_venta', 'amount' => '10', 'concept' => 'Trampa'])
            ->assertSessionHasErrors('type');

        $this->actingAs($cashier)->get("/caja/turnos/{$session->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('cash/show')->where('summary.expected_cash', '90.00')->where('can.close', true));

        // Otro cajero no ve ni cierra el turno ajeno.
        $other = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->actingAs($other)->get("/caja/turnos/{$session->id}")->assertNotFound();
        $this->actingAs($other)->post("/caja/turnos/{$session->id}/cerrar", ['counted_cash' => '90'])->assertNotFound();

        $this->actingAs($cashier)->post("/caja/turnos/{$session->id}/cerrar", ['counted_cash' => '90'])->assertSessionHasNoErrors();
        $this->assertSame(CashSession::CLOSED, $this->inContext(fn () => CashSession::query()->findOrFail($session->id)->status));
    }

    public function test_user_without_cash_permissions_cannot_access_cash(): void
    {
        $user = $this->companyUser(SystemRole::Seller, $this->company);
        // El vendedor sí puede abrir su caja.
        $this->actingAs($user)->get('/caja')->assertOk();

        $this->actingAs($user)->get('/caja/cajas')->assertForbidden();
    }

    public function test_customer_search_and_quick_create_return_json(): void
    {
        $this->actingAs($this->admin)->getJson('/clientes/buscar?q=4567')
            ->assertOk()
            ->assertJsonPath('results.0.id', $this->dniCustomer->id)
            ->assertJsonPath('results.0.document_label', 'DNI');

        $this->actingAs($this->admin)->postJson('/clientes', [
            'document_type' => '1',
            'document_number' => '12345678',
            'name' => 'maria lopez',
        ])->assertCreated()->assertJsonPath('customer.name', 'MARIA LOPEZ');
    }

    public function test_product_search_returns_list_price_and_tax_data(): void
    {
        $product = $this->product('PX');
        $this->withStock($product, '3');

        $this->actingAs($this->admin)->getJson("/catalogo/productos/buscar?q=PX&warehouse_id={$this->main->id}")
            ->assertOk()
            ->assertJsonPath('results.0.price', '10.000000')
            ->assertJsonPath('results.0.igv_affectation', '10')
            ->assertJsonPath('results.0.stock', '3.0000');
    }

    public function test_other_company_cannot_see_sales(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();
        $sale = $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));

        $outsider = $this->companyUser();
        $this->actingAs($outsider)->get("/ventas/{$sale->id}")->assertNotFound();
        $this->actingAs($outsider)->post("/ventas/{$sale->id}/anular", ['reason' => 'Intento externo'])->assertNotFound();
    }
}
