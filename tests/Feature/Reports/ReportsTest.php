<?php

namespace Tests\Feature\Reports;

use App\Domain\Company\Settings\Preferences;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Reports\ReportRegistry;
use App\Domain\Reports\Services\ReportService;
use App\Domain\Reports\Services\ReportTooLargeException;
use App\Domain\Reports\Services\ReportWriter;
use App\Domain\Reports\Support\ReportParameters;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleInstallment;
use App\Domain\Security\SystemRole;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\Sales\SalesTestCase;

class ReportsTest extends SalesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /**
     * Dos ventas al contado de S/ 20 y una anulada.
     */
    private function seedSales(): Sale
    {
        $product = $this->product('R-1');
        $this->withStock($product, '20', '5');
        $this->openSession();
        $this->confirm($this->saleData($product, '2', ['payments' => $this->cashPayment('20.00')]));
        $sale = $this->confirm($this->saleData($product, '2', ['payments' => $this->cashPayment('20.00')]));
        $voided = $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
        $voided->forceFill(['status' => SaleStatus::Voided])->save();

        return $sale;
    }

    public function test_index_respects_permissions(): void
    {
        $this->actingAs($this->admin)->get('/reportes')
            ->assertInertia(fn (Assert $p) => $p->component('reports/index')->has('reports', 8));

        $this->actingAs($this->companyUser(SystemRole::Seller, $this->company))->get('/reportes')->assertForbidden();
        $this->actingAs($this->companyUser(SystemRole::Seller, $this->company))->get('/reportes/ventas')->assertForbidden();
        $this->actingAs($this->admin)->get('/reportes/no-existe')->assertNotFound();
    }

    public function test_sales_preview_filters_and_totals(): void
    {
        $sale = $this->seedSales();

        $this->actingAs($this->admin)->get('/reportes/ventas')
            ->assertInertia(fn (Assert $p) => $p->component('reports/show')
                ->has('preview.rows', 3)
                ->where('preview.truncated', false)
                ->where('preview.totals.total', '50.00')
                ->where('parameters.desde', now()->startOfMonth()->toDateString())
                ->etc());

        $this->actingAs($this->admin)->get('/reportes/ventas?estado=completada&tipo=boleta')
            ->assertInertia(fn (Assert $p) => $p->has('preview.rows', 2)
                ->where('preview.rows.1.venta', $sale->code())
                ->where('preview.totals.total', '40.00')
                ->where('parameters.estado', 'completada')
                ->etc());

        // Valores fuera de las opciones se ignoran.
        $this->actingAs($this->admin)->get('/reportes/ventas?estado=inventado')
            ->assertInertia(fn (Assert $p) => $p->has('preview.rows', 3)->missing('parameters.estado')->etc());
    }

    public function test_product_report_computes_margin_from_kardex_cost(): void
    {
        $this->seedSales();

        $this->actingAs($this->admin)->get('/reportes/productos')
            ->assertInertia(fn (Assert $p) => $p->where('preview.rows.0.codigo', 'R-1')
                ->where('preview.rows.0.cantidad', '4')
                ->where('preview.rows.0.total', '40.00')
                // Valor de venta 33.90 (2 × 16.95), costo 4 × 5 = 20.
                ->where('preview.rows.0.base', '33.90')
                ->where('preview.rows.0.costo', '20.00')
                ->where('preview.rows.0.margen', '13.90')
                ->where('preview.rows.0.margen_pct', '41.00')
                ->etc());
    }

    public function test_customer_aging_uses_installments_and_configurable_buckets(): void
    {
        $product = $this->product('R-2');
        $this->withStock($product, '20');
        $sale = $this->confirm($this->saleData($product, '10', [
            'customer_id' => $this->rucCustomer->id,
            'document_kind' => DocumentKind::Invoice,
            'payment_condition' => PaymentCondition::Credit,
            'installments' => [
                ['due_date' => now()->addDays(30)->toDateString(), 'amount' => '50.00'],
                ['due_date' => now()->addDays(60)->toDateString(), 'amount' => '50.00'],
            ],
        ]));
        $this->inContext(fn () => SaleInstallment::query()->where('sale_id', $sale->id)->where('number', 1)->update(['due_date' => now()->subDays(45)->toDateString()]));
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['reports_aging_buckets' => '15,60']));

        $this->actingAs($this->admin)->get('/reportes/clientes?con_saldo=1')
            ->assertInertia(fn (Assert $p) => $p
                ->where('report.columns.6.label', '1–15 días')
                ->where('report.columns.7.label', '16–60 días')
                ->where('report.columns.8.label', 'Más de 60 días')
                ->has('preview.rows', 1)
                ->where('preview.rows.0.saldo', '100.00')
                ->where('preview.rows.0.por_vencer', '50.00')
                ->where('preview.rows.0.d60', '50.00')
                ->where('preview.rows.0.d15', '0.00')
                ->etc());
    }

    public function test_xlsx_export_runs_in_queue_and_only_the_owner_downloads(): void
    {
        $this->seedSales();

        $this->actingAs($this->admin)->post('/reportes/ventas/exportar', ['format' => 'xlsx', 'estado' => 'completada'])->assertSessionHasNoErrors();

        $export = $this->inContext(fn () => ReportExport::query()->firstOrFail());
        $this->assertSame(ReportExport::READY, $export->status);
        $this->assertSame(2, $export->rows);
        $this->assertSame('completada', $export->parameters['valores']['estado']);
        Storage::disk('local')->assertExists((string) $export->path);

        $reader = new Reader;
        $reader->open(Storage::disk('local')->path((string) $export->path));
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        $this->assertStringStartsWith('Ventas · ', (string) $rows[0][0]);
        $this->assertStringContainsString('Estado: Completada', (string) $rows[1][0]);
        // El lector omite la fila en blanco tras el encabezado del reporte.
        $this->assertSame('Fecha', $rows[2][0]);
        $this->assertCount(3 + 2 + 1, $rows, 'Título, filtros, columnas, 2 ventas y totales.');
        $this->assertSame('TOTAL', end($rows)[0]);
        $this->assertEquals(40.0, end($rows)[12]);

        $this->actingAs($this->admin)->get("/reportes/descargas/{$export->uuid}")->assertOk()->assertDownload("ventas-{$export->created_at?->format('Ymd-His')}.xlsx");

        $other = $this->companyUser(SystemRole::Supervisor, $this->company);
        $this->actingAs($other)->get("/reportes/descargas/{$export->uuid}")->assertNotFound();

        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->actingAs($cashier)->post('/reportes/ventas/exportar', ['format' => 'xlsx'])->assertForbidden();
    }

    public function test_pdf_export_and_row_limit(): void
    {
        $this->seedSales();

        $this->actingAs($this->admin)->post('/reportes/comprobantes/exportar', ['format' => 'pdf'])->assertSessionHasNoErrors();
        $export = $this->inContext(fn () => ReportExport::query()->firstOrFail());
        $this->assertSame(ReportExport::READY, $export->status, (string) $export->error);
        $this->assertStringStartsWith('%PDF', (string) Storage::disk('local')->get((string) $export->path));

        $this->expectException(ReportTooLargeException::class);
        $this->inContext(function () {
            $report = app(ReportRegistry::class)->find('ventas');
            $this->assertNotNull($report);
            app(ReportWriter::class)->pdf($report, new ReportParameters(null, null, null), Storage::disk('local')->path('x.pdf'), 2);
        });
    }

    public function test_invalid_format_and_range_limit(): void
    {
        $this->actingAs($this->admin)->post('/reportes/ventas/exportar', ['format' => 'docx'])->assertSessionHasErrors('format');

        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['reports_max_range_days' => 31]));
        $this->actingAs($this->admin)->get('/reportes/ventas?desde=2026-01-01&hasta=2026-06-30')->assertSessionHasErrors('desde');
        $this->assertSame(0, $this->inContext(fn () => ReportExport::query()->count()));
    }

    public function test_prune_deletes_expired_exports(): void
    {
        $this->seedSales();
        $this->actingAs($this->admin)->post('/reportes/ventas/exportar', ['format' => 'xlsx']);
        $export = $this->inContext(fn () => ReportExport::query()->firstOrFail());

        $this->artisan('reports:prune')->assertSuccessful();
        $this->assertSame(1, $this->inContext(fn () => ReportExport::query()->count()));

        $export->forceFill(['created_at' => now()->subDays(8)])->save();
        $this->artisan('reports:prune')->assertSuccessful();
        $this->assertSame(0, $this->inContext(fn () => ReportExport::query()->count()));
        Storage::disk('local')->assertMissing((string) $export->path);
    }

    public function test_totals_helper_only_sums_flagged_columns(): void
    {
        $columns = [['key' => 'a', 'label' => 'A', 'type' => 'money', 'total' => true], ['key' => 'b', 'label' => 'B', 'type' => 'money']];

        $this->assertSame(['a' => '3.30'], ReportService::totals($columns, [['a' => '1.10', 'b' => '9'], ['a' => '2.20', 'b' => '9'], ['a' => null]]));
    }
}
