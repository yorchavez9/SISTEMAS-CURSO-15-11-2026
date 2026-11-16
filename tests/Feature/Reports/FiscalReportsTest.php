<?php

namespace Tests\Feature\Reports;

use App\Domain\Reports\Models\ReportExport;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

class FiscalReportsTest extends SalesTestCase
{
    use FakesSunatApi;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->connectIntegration($this->company);

        Http::fake([
            "{$this->apiBase}/reportes/registro-ventas*" => function (Request $r) {
                parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

                return ($q['formato'] ?? '') === 'excel'
                    ? Http::response('PK-registro', 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    : Http::response(['estado' => 'exito', 'mensaje' => 'OK', 'datos' => [['serie' => 'F001', 'correlativo' => 7, 'mto_imp_venta' => 118.0]], 'meta' => ['total' => 1]]);
            },
            "{$this->apiBase}/reportes/por-cliente*" => Http::response($this->ok(['cliente' => 'ACME SAC', 'ventas' => 3])),
            "{$this->apiBase}/comprobantes/exportar-zip*" => Http::sequence()
                ->push('PK-zip-contable', 200, ['Content-Type' => 'application/zip'])
                ->push(['estado' => 'error', 'mensaje' => 'No hay comprobantes en el periodo'], 422),
        ]);
    }

    private function apiQuery(Request $r): array
    {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

        return $q;
    }

    public function test_sales_register_is_consulted_with_documented_parameters(): void
    {
        $this->actingAs($this->admin)
            ->get('/reportes/fiscales?reporte=registro-ventas&desde=2026-11-01&hasta=2026-11-15&tipos[]=01&tipos[]=03&estado_sunat=aceptado&consultar=1')
            ->assertInertia(fn (Assert $p) => $p->component('reports/fiscal')
                ->where('hasIntegration', true)
                ->where('error', null)
                ->where('result.data.0.serie', 'F001')
                ->where('result.meta.total', 1)
                ->etc());

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/reportes/registro-ventas')
            && $this->apiQuery($r) === ['fecha_desde' => '2026-11-01', 'fecha_hasta' => '2026-11-15', 'tipos' => ['01', '03'], 'estado_sunat' => 'aceptado', 'formato' => 'json']);

        // Sin «consultar» no se llama a la API.
        Http::assertSentCount(1);
        $this->actingAs($this->admin)->get('/reportes/fiscales?reporte=registro-ventas')->assertOk();
        Http::assertSentCount(1);
    }

    public function test_invalid_parameters_never_reach_the_api(): void
    {
        $this->actingAs($this->admin)
            ->get('/reportes/fiscales?reporte=por-cliente&desde=2026-11-01&hasta=2026-11-15&cliente=123&consultar=1')
            ->assertInertia(fn (Assert $p) => $p->where('result', null)->where('error', 'Ingresa un DNI (8 dígitos) o RUC (11 dígitos).')->etc());

        $this->actingAs($this->admin)
            ->get('/reportes/fiscales?reporte=registro-ventas&desde=2026-11-01&hasta=2026-11-15&estado_sunat=inventado&consultar=1')
            ->assertInertia(fn (Assert $p) => $p->where('result', null)->etc());

        Http::assertNothingSent();

        $this->actingAs($this->admin)
            ->get('/reportes/fiscales?reporte=por-cliente&desde=2026-11-01&hasta=2026-11-15&cliente=20131312955&consultar=1')
            ->assertInertia(fn (Assert $p) => $p->where('result.data.cliente', 'ACME SAC')->etc());
        Http::assertSent(fn (Request $r) => ($this->apiQuery($r)['client_num_doc'] ?? null) === '20131312955' && ! isset($this->apiQuery($r)['formato']));
    }

    public function test_sales_register_excel_is_downloaded_through_the_queue(): void
    {
        $this->actingAs($this->admin)->post('/reportes/fiscales/exportar', [
            'reporte' => 'registro-ventas', 'format' => 'excel', 'desde' => '2026-11-01', 'hasta' => '2026-11-30', 'tipos' => ['01'],
        ])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/reportes/registro-ventas')
            && $this->apiQuery($r) === ['fecha_desde' => '2026-11-01', 'fecha_hasta' => '2026-11-30', 'tipos' => ['01'], 'formato' => 'excel']);

        $export = $this->inContext(fn () => ReportExport::query()->firstOrFail());
        $this->assertSame(ReportExport::READY, $export->status, (string) $export->error);
        $this->assertSame('api:registro-ventas', $export->report);
        $this->assertSame('xlsx', $export->format);
        $this->assertSame('PK-registro', Storage::disk('local')->get((string) $export->path));

        $this->actingAs($this->admin)->get("/reportes/descargas/{$export->uuid}")->assertOk();
        $this->actingAs($this->admin)->get('/reportes/fiscales')
            ->assertInertia(fn (Assert $p) => $p->where('exports.0.report', 'Registro de Ventas (API)')->etc());
    }

    public function test_zip_export_and_api_error_is_reported_on_the_export(): void
    {
        $data = ['reporte' => 'exportar-zip', 'format' => 'zip', 'desde' => '2026-11-01', 'hasta' => '2026-11-30', 'documentos' => 'facturas'];

        $this->actingAs($this->admin)->post('/reportes/fiscales/exportar', $data)->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/comprobantes/exportar-zip')
            && $this->apiQuery($r) === ['fecha_desde' => '2026-11-01', 'fecha_hasta' => '2026-11-30', 'documentos' => 'facturas']);
        $first = $this->inContext(fn () => ReportExport::query()->firstOrFail());
        $this->assertSame(ReportExport::READY, $first->status);
        $this->assertSame('PK-zip-contable', Storage::disk('local')->get((string) $first->path));

        $this->actingAs($this->admin)->post('/reportes/fiscales/exportar', $data)->assertSessionHasNoErrors();
        $second = $this->inContext(fn () => ReportExport::query()->latest('id')->firstOrFail());
        $this->assertSame(ReportExport::FAILED, $second->status);
        $this->assertStringContainsString('No hay comprobantes en el periodo', (string) $second->error);
        $this->assertNull($second->path);

        // Valores no configurados y formatos no documentados se rechazan antes de encolar.
        $this->actingAs($this->admin)->post('/reportes/fiscales/exportar', ['documentos' => 'todo'] + $data)->assertSessionHasErrors('documentos');
        $this->actingAs($this->admin)->post('/reportes/fiscales/exportar', ['format' => 'excel'] + $data)->assertSessionHasErrors('format');
        $this->actingAs($this->admin)->post('/reportes/fiscales/exportar', ['reporte' => 'notas', 'format' => 'pdf'] + $data)->assertSessionHasErrors('format');
        $this->assertSame(2, $this->inContext(fn () => ReportExport::query()->count()));
    }
}
