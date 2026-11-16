<?php

namespace Tests\Feature\Configuration;

use App\Domain\Company\Enums\SeriesType;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Models\ApiSyncChange;
use App\Domain\Company\Models\ApiSyncLog;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Services\ConfigurationSyncService;
use App\Domain\Company\Support\CompanyContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesSunatApi;
use Tests\TestCase;

class SyncTest extends TestCase
{
    use FakesSunatApi;
    use RefreshDatabase;

    private User $admin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->companyUser();
        $this->company = Company::query()->findOrFail($this->admin->default_company_id);
        $this->connectIntegration($this->company);
    }

    private function fakeRemote(array $branches, array $series, array $company = []): void
    {
        Http::fake([
            $this->apiBase.'/empresa' => Http::response($this->ok($this->apiCompany($this->company->ruc, $company))),
            $this->apiBase.'/sucursales*' => Http::response($this->ok($branches)),
            $this->apiBase.'/series*' => Http::response($this->ok($series)),
        ]);
    }

    private function inContext(callable $callback): mixed
    {
        return app(CompanyContext::class)->run($this->company, $callback);
    }

    public function test_preview_detects_differences_without_changing_anything()
    {
        $this->fakeRemote(
            [['id' => 10, 'cod_local' => '0000', 'nombre' => 'Principal', 'direccion' => 'AV. REMOTA 100', 'ubigeo' => '150101', 'es_principal' => true]],
            [['id' => 20, 'tipo' => 'factura', 'serie' => 'F001', 'sucursal_id' => 10, 'correlativo' => 50]],
        );

        $this->actingAs($this->admin)
            ->post(route('configuration.sync.preview'), ['scope' => 'todo'])
            ->assertSessionHasNoErrors();

        $log = $this->inContext(fn () => ApiSyncLog::query()->with('items')->firstOrFail());

        $this->assertSame('borrador', $log->status);
        $this->assertSame(['company', 'establishment', 'series'], $log->items->pluck('entity')->all());
        $this->assertSame(['importar' => 2, 'actualizar' => 1, 'desactivar' => 0], $log->summary);

        // Nada cambió todavía.
        $this->assertNull($this->company->fresh()?->fiscal_address);
        $this->assertDatabaseCount('establishments', 0);
    }

    public function test_apply_only_writes_the_selected_changes()
    {
        $this->fakeRemote(
            [['id' => 10, 'cod_local' => '0000', 'nombre' => 'Principal', 'direccion' => 'AV. REMOTA 100', 'ubigeo' => '150101', 'es_principal' => true]],
            [['id' => 20, 'tipo' => 'factura', 'serie' => 'F001', 'sucursal_id' => 10, 'correlativo' => 50]],
        );
        $this->actingAs($this->admin)->post(route('configuration.sync.preview'), ['scope' => 'todo']);
        $log = $this->inContext(fn () => ApiSyncLog::query()->with('items')->firstOrFail());
        $selected = $log->items->whereIn('entity', ['establishment', 'series'])->pluck('id')->all();

        $this->actingAs($this->admin)
            ->post(route('configuration.sync.apply', $log->id), ['changes' => $selected])
            ->assertSessionHasNoErrors();

        $this->inContext(function () {
            $establishment = Establishment::query()->firstOrFail();
            $series = DocumentSeries::query()->firstOrFail();

            $this->assertSame(10, $establishment->api_id);
            $this->assertTrue($establishment->is_default);
            $this->assertSame(SeriesType::Invoice, $series->document_type);
            $this->assertSame(50, $series->last_number);
            $this->assertTrue($series->is_default);
        });

        // La empresa no se seleccionó: sigue sin dirección fiscal.
        $this->assertNull($this->company->fresh()?->fiscal_address);
        $this->assertSame($this->company->fresh()?->default_establishment_id, $this->inContext(fn () => Establishment::query()->value('id')));
        $this->assertSame('omitido', ApiSyncChange::query()->where('entity', 'company')->value('status'));
    }

    public function test_default_local_igv_is_not_reported_as_a_difference()
    {
        // Settings recién creados: la tasa por defecto (18) debe compararse
        // correctamente con la de la API (18).
        $this->fakeRemote([], []);
        $this->actingAs($this->admin)->post(route('configuration.sync.preview'), ['scope' => 'empresa']);

        $change = $this->inContext(fn () => ApiSyncLog::query()->with('items')->firstOrFail()->items->first());

        $this->assertNotNull($change);
        $this->assertArrayNotHasKey('igv_rate', $change->remote_values ?? []);
        $this->assertArrayNotHasKey('tax_regime', $change->remote_values ?? []);
    }

    public function test_company_sync_updates_tax_settings()
    {
        $this->fakeRemote([], [], ['tax_regime' => 'rus', 'tasa_igv_vigente' => 0]);
        $this->actingAs($this->admin)->post(route('configuration.sync.preview'), ['scope' => 'empresa']);
        $log = $this->inContext(fn () => ApiSyncLog::query()->with('items')->firstOrFail());

        $this->actingAs($this->admin)->post(route('configuration.sync.apply', $log->id), ['changes' => $log->items->pluck('id')->all()]);

        $settings = $this->inContext(fn () => $this->company->fresh()?->settingsOrDefault());
        $this->assertSame('rus', $settings?->tax_regime);
        $this->assertSame('0.0000', $settings?->igv_rate);
        $this->assertSame('AV. REMOTA 100', $this->company->fresh()?->fiscal_address);
    }

    public function test_series_correlative_never_decreases()
    {
        $this->inContext(function () {
            $establishment = Establishment::create(['api_id' => 10, 'cod_local' => '0000', 'name' => 'Principal', 'address' => 'X', 'is_active' => true]);
            DocumentSeries::create(['establishment_id' => $establishment->id, 'api_id' => 20, 'document_type' => SeriesType::Invoice, 'series' => 'F001', 'last_number' => 80]);
        });

        $this->fakeRemote(
            [['id' => 10, 'cod_local' => '0000', 'nombre' => 'Principal', 'direccion' => 'X', 'es_principal' => false]],
            [['id' => 20, 'tipo' => 'factura', 'serie' => 'F001', 'sucursal_id' => 10, 'correlativo' => 30]],
        );
        $this->actingAs($this->admin)->post(route('configuration.sync.preview'), ['scope' => 'series']);
        $log = $this->inContext(fn () => ApiSyncLog::query()->with('items')->firstOrFail());

        $this->actingAs($this->admin)->post(route('configuration.sync.apply', $log->id), ['changes' => $log->items->pluck('id')->all()]);

        $this->assertSame(80, $this->inContext(fn () => DocumentSeries::query()->value('last_number')));
    }

    public function test_real_api_shape_nested_branch_and_orphan_series_do_not_block_the_sync()
    {
        // Forma real de GET /series (verificada el 15/11/2026): sucursal anidada.
        Http::fake([
            $this->apiBase.'/empresa' => Http::response($this->ok($this->apiCompany('20161515648', ['razon_social' => 'CUENTA REAL SAC']))),
            $this->apiBase.'/sucursales*' => Http::response($this->ok([
                ['id' => 14, 'nombre' => 'Sucursal Principal', 'cod_local' => '0001', 'direccion' => 'AV. PRINCIPAL 123', 'ubigeo' => '150101', 'es_principal' => true, 'activo' => true],
                ['id' => 67, 'nombre' => 'Sucursal Norte', 'cod_local' => '0004', 'direccion' => 'AV. ARGENTINA 1234', 'ubigeo' => '150101', 'es_principal' => false, 'activo' => true],
            ])),
            $this->apiBase.'/series*' => Http::response($this->ok([
                ['id' => 47, 'tipo' => 'factura', 'tipo_documento' => '01', 'serie' => 'F001', 'correlativo' => 995, 'sucursal' => ['id' => 14, 'nombre' => 'Sucursal Principal', 'cod_local' => '0001'], 'activo' => true],
                ['id' => 264, 'tipo' => 'boleta', 'tipo_documento' => '03', 'serie' => 'B002', 'correlativo' => 2, 'sucursal' => ['id' => 67, 'nombre' => 'Sucursal Norte', 'cod_local' => '0004'], 'activo' => true],
                // Sucursal que ya no está en la lista ni en el sistema: se omite.
                ['id' => 158, 'tipo' => 'factura', 'tipo_documento' => '01', 'serie' => 'F020', 'correlativo' => 1, 'sucursal' => ['id' => 99, 'nombre' => 'Borrada', 'cod_local' => '0099'], 'activo' => true],
            ])),
        ]);

        $integration = $this->inContext(fn () => ApiIntegration::query()->firstOrFail());
        $log = app(ConfigurationSyncService::class)->syncAll($this->company, $this->admin);

        $this->assertSame('aplicado', $log->status);
        $this->assertSame('20161515648', $this->company->fresh()?->ruc);
        $this->assertSame('0004', $this->inContext(fn () => DocumentSeries::query()->where('series', 'B002')->firstOrFail()->establishment?->cod_local));
        $this->assertSame(995, $this->inContext(fn () => DocumentSeries::query()->where('series', 'F001')->value('last_number')));
        $this->assertFalse($this->inContext(fn () => DocumentSeries::query()->where('series', 'F020')->exists()));
        $this->assertSame('omitido', $log->items()->where('entity_key', 'factura:F020')->value('status'));
        $this->assertNotNull($integration);
    }

    public function test_sync_takes_the_ruc_of_the_api_account()
    {
        Http::fake([$this->apiBase.'/empresa' => Http::response($this->ok($this->apiCompany('20100070970')))]);

        $this->actingAs($this->admin)->post(route('configuration.sync.preview'), ['scope' => 'empresa'])->assertSessionHasNoErrors();
        $log = $this->inContext(fn () => ApiSyncLog::query()->with('items')->firstOrFail());
        $this->assertSame('20100070970', $log->items->first()?->remote_values['ruc'] ?? null);

        $this->actingAs($this->admin)->post(route('configuration.sync.apply', $log->id), ['changes' => $log->items->pluck('id')->all()]);
        $this->assertSame('20100070970', $this->company->fresh()?->ruc);
    }

    public function test_sync_is_blocked_if_the_ruc_belongs_to_another_company_here()
    {
        Company::factory()->create(['ruc' => '20100070970']);
        Http::fake([$this->apiBase.'/empresa' => Http::response($this->ok($this->apiCompany('20100070970')))]);

        $this->actingAs($this->admin)
            ->post(route('configuration.sync.preview'), ['scope' => 'empresa'])
            ->assertSessionHasErrors('scope');

        $this->assertDatabaseCount('api_sync_logs', 0);
    }

    public function test_a_processed_sync_cannot_be_applied_again()
    {
        $this->fakeRemote([], [], ['nombre_comercial' => 'Nuevo nombre']);
        $this->actingAs($this->admin)->post(route('configuration.sync.preview'), ['scope' => 'empresa']);
        $log = $this->inContext(fn () => ApiSyncLog::query()->firstOrFail());

        $this->actingAs($this->admin)->post(route('configuration.sync.discard', $log->id));
        $this->actingAs($this->admin)
            ->post(route('configuration.sync.apply', $log->id), ['changes' => []])
            ->assertSessionHasErrors('changes');
    }

    public function test_sync_logs_of_another_company_are_not_reachable()
    {
        $other = $this->companyUser();
        $otherCompany = Company::query()->findOrFail($other->default_company_id);
        $foreignLog = app(CompanyContext::class)->run($otherCompany, fn () => ApiSyncLog::create(['scope' => 'todo', 'status' => 'borrador']));

        $this->actingAs($this->admin)
            ->post(route('configuration.sync.apply', $foreignLog->id), ['changes' => []])
            ->assertNotFound();
    }
}
