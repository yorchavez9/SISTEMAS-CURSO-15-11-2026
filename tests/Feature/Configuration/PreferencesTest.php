<?php

namespace Tests\Feature\Configuration;

use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Company\Models\CompanySetting;
use App\Domain\Company\Settings\PreferenceCatalog;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Models\PaymentMethod;
use App\Domain\Security\SystemRole;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Sales\SalesTestCase;

class PreferencesTest extends SalesTestCase
{
    private function prefs(): Preferences
    {
        return app(Preferences::class);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function setPrefs(array $values): void
    {
        $this->inContext(fn () => $this->prefs()->update($this->company, $this->admin, $values));
    }

    public function test_defaults_come_from_the_catalog(): void
    {
        $all = $this->inContext(fn () => $this->prefs()->all());

        foreach (PreferenceCatalog::definitions() as $key => $definition) {
            $this->assertArrayHasKey($key, $all);
        }

        $this->assertSame('V-', $all['sales_number_prefix']);
        $this->assertSame('700.00', $all['boleta_identification_threshold']);
        $this->assertFalse($all['allow_negative_stock']);
    }

    public function test_update_stores_only_changes_and_column_values(): void
    {
        $this->setPrefs(['sales_number_prefix' => 'vt-', 'number_padding' => 4, 'icbper_amount' => '0.60', 'allow_negative_stock' => true]);

        $settings = $this->inContext(fn () => CompanySetting::query()->firstOrFail());
        // billing_enabled=false lo fija SalesTestCase.
        $this->assertSame(['billing_enabled' => false, 'sales_number_prefix' => 'VT-', 'number_padding' => 4], $settings->preferences);
        $this->assertSame('0.60', $settings->icbper_amount);
        $this->assertTrue($settings->allow_negative_stock);

        $product = $this->product();
        $this->openSession();
        // Stock negativo permitido por la preferencia.
        $sale = $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
        $this->assertSame('VT-0001', $sale->code());
    }

    public function test_validation_uses_catalog_rules(): void
    {
        try {
            $this->setPrefs(['sales_number_prefix' => 'MUY-LARGO', 'number_padding' => 50, 'cash_denominations' => ['-1']]);
            $this->fail('Debió validar.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sales_number_prefix', $e->errors());
            $this->assertArrayHasKey('number_padding', $e->errors());
            $this->assertArrayHasKey('cash_denominations.0', $e->errors());
        }

        try {
            $this->setPrefs(['sales_enabled_document_kinds' => ['factura'], 'sales_default_document_kind' => 'boleta']);
            $this->fail('El predeterminado debe estar habilitado.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sales_default_document_kind', $e->errors());
        }
    }

    public function test_disabled_document_kind_and_credit_are_rejected(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();
        $this->setPrefs(['sales_enabled_document_kinds' => ['boleta'], 'sales_default_document_kind' => 'boleta', 'sales_allow_credit' => false]);

        try {
            $this->confirm($this->saleData($product, '1', ['document_kind' => DocumentKind::SaleNote, 'payments' => $this->cashPayment('10.00')]));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('document_kind', $e->errors());
        }

        try {
            $this->confirm($this->saleData($product, '1', [
                'customer_id' => $this->dniCustomer->id,
                'payment_condition' => PaymentCondition::Credit,
                'installments' => [['due_date' => now()->addDays(10)->toDateString(), 'amount' => '10.00']],
            ]));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment_condition', $e->errors());
        }
    }

    public function test_cash_session_can_be_optional(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->setPrefs(['sales_require_cash_session' => false]);

        $sale = $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));

        $this->assertNull($sale->cash_session_id);
        $this->assertSame('10.00', $sale->paid_amount);
    }

    public function test_cash_tolerance_and_custom_denominations(): void
    {
        $this->setPrefs(['cash_difference_tolerance' => '1.00', 'cash_denominations' => ['100', '1']]);
        $session = $this->openSession(amount: '10');
        $service = app(CashSessionService::class);

        try {
            $this->inContext(fn () => $service->close($this->admin, $session, null, ['50' => 1], null));
            $this->fail('50 no es una denominación configurada.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('counts', $e->errors());
        }

        $closed = $this->inContext(fn () => $service->close($this->admin, $session, '9.50', null, null));
        $this->assertSame('-0.50', $closed->difference);
    }

    public function test_ivap_rate_is_configurable(): void
    {
        $product = $this->product();
        $this->inContext(fn () => $product->update(['igv_affectation' => '17', 'sale_price' => '110']));
        $this->withStock($product, '10');
        $this->openSession();
        $this->setPrefs(['ivap_rate' => '10']);

        $sale = $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('110.00')]));

        $this->assertSame('100.00', $sale->op_gravadas);
        $this->assertSame('10.00', $sale->igv);
    }

    public function test_preferences_page_and_permission(): void
    {
        $this->actingAs($this->admin)->get('/configuracion/preferencias')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('configuration/preferences')
                ->where('canEdit', true)
                ->where('groups.0.key', 'ventas'));

        $this->actingAs($this->admin)->put('/configuracion/preferencias', ['sales_number_prefix' => 'X-'])
            ->assertRedirect('/configuracion/preferencias')
            ->assertSessionHasNoErrors();
        $this->assertSame('X-', $this->inContext(fn () => $this->prefs()->string('sales_number_prefix')));

        $supervisor = $this->companyUser(SystemRole::Supervisor, $this->company);
        $this->actingAs($supervisor)->put('/configuracion/preferencias', ['sales_number_prefix' => 'Y-'])->assertForbidden();
    }

    public function test_payment_methods_crud_rules(): void
    {
        $this->actingAs($this->admin)->post('/configuracion/medios-de-pago', [
            'name' => 'Izipay', 'kind' => 'tarjeta', 'requires_reference' => true, 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->inContext(fn () => PaymentMethod::query()->where('name', 'Izipay')->value('requires_reference')));

        // No se puede dejar la empresa sin efectivo activo.
        $cash = $this->cashMethod();
        $this->actingAs($this->admin)->put("/configuracion/medios-de-pago/{$cash->id}", [
            'name' => 'Efectivo', 'kind' => 'efectivo', 'affects_cash' => true, 'is_active' => false,
        ])->assertSessionHasErrors('is_active');

        // Con pagos registrados no se elimina.
        $product = $this->product();
        $this->withStock($product, '5');
        $this->openSession();
        $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
        $this->actingAs($this->admin)->delete("/configuracion/medios-de-pago/{$cash->id}")->assertSessionHasErrors('method');

        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->actingAs($cashier)->post('/configuracion/medios-de-pago', ['name' => 'X', 'kind' => 'otro'])->assertForbidden();
    }

    public function test_user_establishments_are_assigned_and_enforced(): void
    {
        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $north = $this->secondary->establishment_id;

        $this->actingAs($this->admin)->put("/admin/usuarios/{$cashier->id}", [
            'name' => $cashier->name, 'roles' => ['Cajero'], 'is_active' => true, 'establishments' => [$north],
        ])->assertSessionHasNoErrors();

        // La caja de la sucursal principal ya no le está permitida.
        try {
            $this->openSession($cashier);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertStringContainsString('No tienes acceso', $e->getMessage());
        }

        $this->actingAs($this->admin)->get('/admin/usuarios')
            ->assertInertia(fn (Assert $page) => $page->has('establishments', 2));
    }
}
