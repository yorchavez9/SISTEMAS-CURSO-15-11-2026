<?php

namespace Tests\Feature\Reports;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Security\SystemRole;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Sales\SalesTestCase;

class DashboardDataTest extends SalesTestCase
{
    public function test_dashboard_aggregates_sales_payments_and_products(): void
    {
        $product = $this->product('D-1');
        $this->withStock($product, '10');
        $this->openSession();
        $this->confirm($this->saleData($product, '2', ['payments' => $this->cashPayment('20.00')]));
        $sale = $this->confirm($this->saleData($product, '2', ['payments' => $this->cashPayment('20.00')]));
        $total = (string) $sale->total;

        $voided = $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
        $voided->forceFill(['status' => SaleStatus::Voided])->save();

        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['dashboard_cache_seconds' => 0]));

        $this->actingAs($this->admin)->get('/dashboard')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('dashboard')
                ->where('dashboard.kpis.today.count', 2)
                ->where('filters.all_branches', true)
                ->where('filters.sucursal', null)
                ->where('dashboard.topProducts.0.code', 'D-1')
                ->where('dashboard.topProducts.0.quantity', '4.0000')
                ->where('dashboard.byMethod.0.label', 'Efectivo')
                ->has('dashboard.daily', 30)
                ->where('dashboard.daily.29.count', 2)
                ->has('dashboard.recentSales', 3)
                ->etc());

        $props = $this->actingAs($this->admin)->get('/dashboard')->viewData('page')['props'];
        $this->assertSame(bcmul($total, '2', 2), $props['dashboard']['kpis']['today']['total']);
    }

    public function test_preferences_shape_the_dashboard_and_cache_it(): void
    {
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['dashboard_daily_days' => 7, 'dashboard_cache_seconds' => 60]));

        $this->actingAs($this->admin)->get('/dashboard')
            ->assertInertia(fn (Assert $p) => $p->has('dashboard.daily', 7)->where('dashboard.kpis.today.count', 0)->etc());

        $product = $this->product('D-2');
        $this->withStock($product, '5');
        $this->openSession();
        $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));

        // Dentro del tiempo de caché el panel no se recalcula.
        $this->actingAs($this->admin)->get('/dashboard')
            ->assertInertia(fn (Assert $p) => $p->where('dashboard.kpis.today.count', 0)->etc());

        // Un rango distinto es otra entrada de caché.
        $this->actingAs($this->admin)->get('/dashboard?desde='.now()->subDay()->toDateString().'&hasta='.now()->toDateString())
            ->assertInertia(fn (Assert $p) => $p->where('dashboard.kpis.today.count', 1)->etc());
    }

    public function test_users_without_all_branches_only_see_their_establishment(): void
    {
        $seller = $this->companyUser(SystemRole::Seller, $this->company);
        [$main, $north] = $this->inContext(fn () => [
            Establishment::query()->where('cod_local', '0000')->firstOrFail(),
            Establishment::query()->where('cod_local', '0001')->firstOrFail(),
        ]);
        $this->inContext(fn () => app(EstablishmentAccess::class)->assign($seller, [$main->id]));

        $this->actingAs($seller)->get("/dashboard?sucursal={$north->id}")
            ->assertInertia(fn (Assert $p) => $p->where('filters.all_branches', false)
                ->where('filters.sucursal', $main->id)
                ->has('establishments', 1)
                ->where('dashboard.byEstablishment', [])
                ->etc());

        // Con el permiso, puede elegir cualquiera.
        $this->actingAs($this->admin)->get("/dashboard?sucursal={$north->id}")
            ->assertInertia(fn (Assert $p) => $p->where('filters.sucursal', $north->id)->has('establishments', 2)->etc());
    }

    public function test_alerts_report_low_stock_and_document_problems(): void
    {
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['dashboard_cache_seconds' => 0]));
        $product = $this->product('D-3');
        $this->withStock($product, '2');
        $this->inContext(fn () => ProductStock::query()->where('product_id', $product->id)->update(['min_stock' => '5']));

        $this->openSession();
        $sale = $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
        $this->inContext(fn () => ElectronicDocument::query()->where('source_id', $sale->id)->update(['status' => ElectronicStatus::Rejected->value]));

        $this->actingAs($this->admin)->get('/dashboard')
            ->assertInertia(fn (Assert $p) => $p->where('dashboard.alerts', fn ($alerts) => collect($alerts)->pluck('key')->intersect(['stock', 'documents'])->count() === 2)
                ->where('dashboard.kpis.documents.rejected', 1)
                ->etc());
    }
}
