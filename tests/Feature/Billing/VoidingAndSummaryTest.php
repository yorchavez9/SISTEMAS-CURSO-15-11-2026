<?php

namespace Tests\Feature\Billing;

use App\Console\Commands\SendDailySummaries;
use App\Console\Commands\TrackElectronicDocuments;
use App\Domain\Billing\Enums\BatchKind;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\SunatBatch;
use App\Domain\Billing\Services\VoidingService;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\DocumentStatus;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Sale;
use App\Domain\Security\SystemRole;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

class VoidingAndSummaryTest extends SalesTestCase
{
    use FakesSunatApi;

    private int $nextId = 500;

    private int $productSeq = 1;

    /** Estado SUNAT que devuelve /estado de los lotes. */
    private string $batchOutcome = 'aceptado';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->connectIntegration($this->company);
        $this->prefs(['billing_enabled' => true]);

        Http::fake([
            "{$this->apiBase}/facturas" => fn () => Http::response($this->ok(['id' => $this->nextId++, 'serie' => 'F001', 'correlativo' => 126, 'sunat_status' => 'aceptado']), 201),
            "{$this->apiBase}/boletas" => fn (Request $r) => Http::response($this->ok([
                'id' => $this->nextId++, 'serie' => 'B001', 'correlativo' => 871,
                'sunat_status' => ($r->data()['solo_registro'] ?? false) ? 'pendiente' : 'aceptado',
            ]), 201),
            "{$this->apiBase}/anulaciones" => fn () => Http::response($this->ok(['id' => 77, 'ticket' => '1700000000077', 'sunat_status' => 'enviado']), 201),
            "{$this->apiBase}/resumenes" => fn () => Http::response($this->ok(['id' => 88, 'ticket' => '1700000000088', 'sunat_status' => 'enviado']), 201),
            "{$this->apiBase}/anulaciones/77/estado" => fn () => Http::response($this->ok(['id' => 77, 'ticket' => '1700000000077', 'sunat_status' => $this->batchOutcome, 'sunat_codigo' => '0'])),
            "{$this->apiBase}/resumenes/88/estado" => fn () => Http::response($this->ok(['id' => 88, 'ticket' => '1700000000088', 'sunat_status' => $this->batchOutcome])),
            "{$this->apiBase}/*" => Http::response('archivo', 200, ['Content-Type' => 'application/octet-stream']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function prefs(array $values): void
    {
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, $values));
    }

    private function sale(DocumentKind $kind = DocumentKind::Invoice, string $quantity = '2'): Sale
    {
        $product = $this->product('V-'.$this->productSeq++);
        $this->withStock($product, '10', '3');

        if ($this->inContext(fn () => app(CashSessionService::class)->currentFor($this->admin)) === null) {
            $this->openSession();
        }

        return $this->confirm($this->saleData($product, $quantity, [
            'document_kind' => $kind,
            'customer_id' => $kind === DocumentKind::Invoice ? $this->rucCustomer->id : $this->dniCustomer->id,
            'payments' => $this->cashPayment(number_format(10 * (float) $quantity, 2, '.', '')),
        ]));
    }

    private function doc(Sale $sale): ElectronicDocument
    {
        return $this->inContext(fn () => ElectronicDocument::query()->where('source_id', $sale->id)->firstOrFail());
    }

    private function track(): void
    {
        $this->travel(2)->hours();
        $this->artisan(TrackElectronicDocuments::class)->assertSuccessful();
    }

    public function test_plan_chooses_route_by_type_status_and_deadline(): void
    {
        $invoice = $this->doc($this->sale());
        $boleta = $this->doc($this->sale(DocumentKind::Receipt));
        $plan = fn (ElectronicDocument $d) => $this->inContext(fn () => app(VoidingService::class)->plan($d->fresh() ?? $d));

        $this->assertSame('baja', $plan($invoice)['route']);
        $this->assertSame('resumen_anulacion', $plan($boleta)['route']);
        $this->assertSame(7, $plan($invoice)['days_left']);
        $this->assertFalse($plan($invoice)['alert']);

        $this->travel(5)->days();
        $this->assertTrue($plan($invoice)['alert']);

        $this->travel(3)->days();
        $this->assertSame('nota_credito', $plan($invoice)['route']);

        // Plazo configurable.
        $this->prefs(['void_deadline_days' => 10]);
        $this->assertSame('baja', $plan($invoice)['route']);

        // No aceptado → local.
        $this->prefs(['billing_enabled' => false]);
        $this->assertSame('local', $plan($this->doc($this->sale()))['route']);
    }

    public function test_voiding_communication_voids_sale_on_acceptance(): void
    {
        $sale = $this->sale();
        $invoice = $this->doc($sale);

        $this->actingAs($this->admin)->post("/comprobantes/{$invoice->id}/anular", ['reason' => 'Error en datos del cliente'])->assertSessionHasNoErrors();

        Http::assertSent(function (Request $r) use ($invoice): bool {
            $body = $r->data();

            return str_ends_with($r->url(), '/anulaciones')
                && $body['fecha_generacion'] === $invoice->issue_date->toDateString()
                && $body['fecha_comunicacion'] === now()->toDateString()
                && $body['detalles'] === [['tipo_documento' => '01', 'serie' => 'F001', 'correlativo' => '126', 'motivo' => 'Error en datos del cliente']];
        });

        $batch = $this->inContext(fn () => SunatBatch::query()->firstOrFail());
        $this->assertSame(ElectronicStatus::Registered, $batch->status);
        $this->assertSame('1700000000077', $batch->ticket);
        // Hasta que SUNAT acepta, la venta sigue igual.
        $this->assertSame(SaleStatus::Completed, $sale->fresh()?->status);

        // Una segunda solicitud se bloquea mientras la primera está en curso.
        $this->actingAs($this->admin)->post("/comprobantes/{$invoice->id}/anular", ['reason' => 'Otra vez más'])->assertSessionHasErrors('document');

        $this->track();

        $this->assertSame(ElectronicStatus::Accepted, $batch->fresh()?->status);
        $fresh = $invoice->fresh();
        $this->assertSame(ElectronicStatus::Voided, $fresh?->status);
        $this->assertSame('pendiente', $fresh?->refund_status);
        $this->assertSame('20.00', $fresh?->refund_amount);
        $this->assertSame(SaleStatus::Voided, $sale->fresh()?->status);
        $this->assertSame(1, $this->inContext(fn () => StockMovement::query()->where('type', MovementType::SaleReturn)->count()));

        // La caja paga la devolución desde el comprobante anulado.
        $this->actingAs($this->admin)->post("/comprobantes/{$invoice->id}/devolucion", ['payment_method_id' => $this->cashMethod()->id])->assertSessionHasNoErrors();
        $this->assertSame('pagado', $invoice->fresh()?->refund_status);
    }

    public function test_boleta_is_voided_by_summary_with_api_id(): void
    {
        $boleta = $this->doc($this->sale(DocumentKind::Receipt));

        $this->inContext(fn () => app(VoidingService::class)->request($this->admin, $boleta, 'Cliente solicita anulación'));

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/resumenes')
            && $r->data() === ['fecha_resumen' => $boleta->issue_date->toDateString(), 'anular' => [['id' => $boleta->api_id, 'motivo' => 'Cliente solicita anulación']]]);
        $this->assertSame(BatchKind::SummaryVoiding, $this->inContext(fn () => SunatBatch::query()->firstOrFail()->kind));

        $this->track();
        $this->assertSame(ElectronicStatus::Voided, $boleta->fresh()?->status);
    }

    public function test_rejected_voiding_keeps_document_and_allows_new_request(): void
    {
        $this->batchOutcome = 'rechazado';
        $invoice = $this->doc($this->sale());

        $this->inContext(fn () => app(VoidingService::class)->request($this->admin, $invoice, 'Error en datos'));
        $this->track();

        $this->assertSame(ElectronicStatus::Rejected, $this->inContext(fn () => SunatBatch::query()->firstOrFail()->status));
        $this->assertSame(ElectronicStatus::Accepted, $invoice->fresh()?->status);
        $this->assertSame('baja', $this->inContext(fn () => app(VoidingService::class)->plan($invoice->fresh() ?? $invoice))['route']);
    }

    public function test_daily_summary_sends_pending_boletas_and_accepts_them(): void
    {
        $this->prefs(['boleta_send_mode' => 'resumen', 'billing_summary_time' => '23:00']);
        $this->travelTo(now()->setTime(10, 0));
        $sale = $this->sale(DocumentKind::Receipt);
        $boleta = $this->doc($sale);

        $this->assertSame(ElectronicStatus::Registered, $boleta->status);
        $this->assertSame('pendiente', $boleta->sunat_status);
        $this->assertNull($boleta->next_check_at, 'Solo registro: no se consulta hasta el resumen.');

        // Antes de la hora configurada no se crea.
        $this->artisan(SendDailySummaries::class)->assertSuccessful();
        $this->assertSame(0, $this->inContext(fn () => SunatBatch::query()->count()));

        // Con la preferencia apagada tampoco.
        $this->prefs(['billing_summary_auto' => false]);
        $this->artisan(SendDailySummaries::class, ['--force' => true])->assertSuccessful();
        $this->assertSame(0, $this->inContext(fn () => SunatBatch::query()->count()));

        $this->prefs(['billing_summary_auto' => true]);
        $this->travelTo(now()->setTime(23, 5));
        $this->artisan(SendDailySummaries::class)->assertSuccessful();

        $batch = $this->inContext(fn () => SunatBatch::query()->firstOrFail());
        $this->assertSame(BatchKind::Summary, $batch->kind);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/resumenes') && $r->data() === ['fecha_resumen' => $boleta->issue_date->toDateString()]);

        // No se duplica en la siguiente ejecución.
        $this->artisan(SendDailySummaries::class)->assertSuccessful();
        $this->assertSame(1, $this->inContext(fn () => SunatBatch::query()->count()));

        $this->track();
        $this->assertSame(ElectronicStatus::Accepted, $boleta->fresh()?->status);
        $this->assertSame(DocumentStatus::Issued, $sale->fresh()?->document_status);
        $this->assertTrue($this->inContext(fn () => $boleta->files()->exists()));
    }

    public function test_pages_and_permissions(): void
    {
        $invoice = $this->doc($this->sale());

        $this->actingAs($this->admin)->get("/comprobantes/{$invoice->id}")
            ->assertInertia(fn (Assert $p) => $p->where('voidPlan.route', 'baja'));

        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->actingAs($cashier)->get("/comprobantes/{$invoice->id}")->assertInertia(fn (Assert $p) => $p->where('voidPlan', null));
        $this->actingAs($cashier)->post("/comprobantes/{$invoice->id}/anular", ['reason' => 'No autorizado'])->assertForbidden();

        $this->inContext(fn () => app(VoidingService::class)->request($this->admin, $invoice, 'Error de prueba'));
        $batch = $this->inContext(fn () => SunatBatch::query()->firstOrFail());

        $this->actingAs($this->admin)->get('/comprobantes/lotes')->assertOk()->assertInertia(fn (Assert $p) => $p->component('billing/batches/index')->has('batches.data', 1));
        $this->actingAs($this->admin)->get("/comprobantes/lotes/{$batch->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('billing/batches/show')->where('batch.payload.detalles.0.serie', 'F001')->where('can.refresh', true));
        $this->actingAs($this->admin)->post("/comprobantes/lotes/{$batch->id}/consultar")->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/comprobantes/lotes/resumen', ['date' => now()->toDateString()])->assertSessionHasErrors('date');

        $this->actingAs($this->companyUser())->get("/comprobantes/lotes/{$batch->id}")->assertNotFound();
    }
}
