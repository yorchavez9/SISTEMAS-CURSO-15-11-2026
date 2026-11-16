<?php

namespace Tests\Feature\Billing;

use App\Console\Commands\TrackElectronicDocuments;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\DocumentFile;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Services\ElectronicDocumentService;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Sales\Actions\VoidSaleAction;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\DocumentStatus;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Models\Sale;
use App\Domain\Security\SystemRole;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

class BillingTest extends SalesTestCase
{
    use FakesSunatApi;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->connectIntegration($this->company);
        // Estas pruebas cubren el modo diferido (consulta programada); el tiempo
        // real se prueba en RealtimeIssueTest.
        $this->setPrefs(['billing_enabled' => true, 'billing_realtime_wait_seconds' => 0]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function setPrefs(array $values): void
    {
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, $values));
    }

    private function document(Sale $sale): ElectronicDocument
    {
        return $this->inContext(fn () => ElectronicDocument::query()->where('source_id', $sale->id)->firstOrFail());
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function fakeCreate(string $resource, array $remote, int $status = 201): void
    {
        Http::fake([
            "{$this->apiBase}/{$resource}" => Http::response($this->ok($remote), $status),
        ]);
    }

    private function boletaSale(string $quantity = '1', string $amount = '10.00'): Sale
    {
        $product = $this->product();
        $this->withStock($product, '20');
        $this->openSession();

        return $this->confirm($this->saleData($product, $quantity, ['payments' => $this->cashPayment($amount)]));
    }

    public function test_sale_creates_document_and_issues_boleta_with_collection_fields(): void
    {
        $this->fakeCreate('boletas', ['id' => 501, 'serie' => 'B001', 'correlativo' => 871, 'sunat_status' => 'enviado', 'mto_imp_venta' => 10]);

        $sale = $this->boletaSale();
        $document = $this->document($sale);

        $this->assertSame(ElectronicStatus::Registered, $document->status);
        $this->assertSame(501, $document->api_id);
        $this->assertSame('B001-00000871', $document->fullNumber());
        $this->assertNotNull($document->next_check_at);
        $this->assertSame(DocumentStatus::Sent, $sale->fresh()?->document_status);

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->method() === 'POST'
                && str_ends_with($request->url(), '/boletas')
                && $body['serie'] === 'B001'
                && ! array_key_exists('correlativo', $body)
                && ! array_key_exists('enviar_automatico', $body)
                && $body['forma_pago'] === 'Contado'
                && $body['cliente'] === ['tipo_doc' => '0', 'num_doc' => '99999999', 'razon_social' => 'CLIENTES VARIOS']
                && $body['items'][0]['precio_unitario'] === 10
                && $body['items'][0]['tip_afe_igv'] === '10'
                && ! $request->hasHeader('Idempotency-Key');
        });
    }

    public function test_status_check_accepts_and_downloads_files(): void
    {
        $this->fakeCreate('boletas', ['id' => 501, 'serie' => 'B001', 'correlativo' => 871, 'sunat_status' => 'enviado']);
        $sale = $this->boletaSale();
        $document = $this->document($sale);

        Http::fake([
            "{$this->apiBase}/boletas/501" => Http::response($this->ok(['id' => 501, 'serie' => 'B001', 'correlativo' => 871, 'sunat_status' => 'aceptado', 'sunat_codigo' => '0', 'sunat_mensaje' => 'La Boleta numero B001-871, ha sido aceptada', 'mto_imp_venta' => 10])),
            "{$this->apiBase}/boletas/501/xml" => Http::response('<xml/>', 200, ['Content-Type' => 'application/xml']),
            "{$this->apiBase}/boletas/501/cdr" => Http::response('PKcdr', 200, ['Content-Type' => 'application/zip']),
            "{$this->apiBase}/boletas/501/pdf*" => Http::response('%PDF', 200, ['Content-Type' => 'application/pdf']),
        ]);

        $this->travel(2)->minutes();
        $this->artisan(TrackElectronicDocuments::class)->assertSuccessful();

        $document->refresh();
        $this->assertSame(ElectronicStatus::Accepted, $document->status);
        $this->assertSame('0', $document->sunat_code);
        $this->assertFalse($document->totals_mismatch);
        $this->assertSame(DocumentStatus::Issued, $sale->fresh()?->document_status);

        $files = $this->inContext(fn () => DocumentFile::query()->pluck('kind')->sort()->values()->all());
        $this->assertSame(['cdr', 'pdf_ticket-80', 'xml'], $files);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/pdf?format=ticket-80'));

        $pdf = $this->inContext(fn () => DocumentFile::query()->where('kind', 'pdf_ticket-80')->firstOrFail());
        Storage::disk('local')->assertExists($pdf->path);
        $this->assertSame(hash('sha256', '%PDF'), $pdf->sha256);
    }

    public function test_validation_error_can_be_retried(): void
    {
        Http::fake(["{$this->apiBase}/boletas" => Http::sequence()
            ->push(['estado' => 'error', 'mensaje' => 'Datos inválidos', 'errores' => ['items.0.unidad' => ['Unidad no válida']]], 422)
            ->push($this->ok(['id' => 9, 'serie' => 'B001', 'correlativo' => 1, 'sunat_status' => 'enviado']), 201)]);

        $sale = $this->boletaSale();
        $document = $this->document($sale);

        $this->assertSame(ElectronicStatus::ValidationError, $document->status);
        $this->assertSame('Datos inválidos', $document->last_error);
        $this->assertSame(DocumentStatus::Failed, $sale->fresh()?->document_status);

        $retried = $this->inContext(fn () => app(ElectronicDocumentService::class)->issue($document, $this->admin));
        $this->assertSame(ElectronicStatus::Registered, $retried->status);
        $this->assertSame(2, $retried->attempts);
    }

    public function test_timeout_leaves_document_uncertain_without_blind_retry(): void
    {
        $calls = 0;
        Http::fake(["{$this->apiBase}/boletas" => function () use (&$calls) {
            $calls++;

            throw new ConnectionException('timeout');
        }]);

        $sale = $this->boletaSale();
        $document = $this->document($sale);

        $this->assertSame(ElectronicStatus::Uncertain, $document->status);
        $this->assertNull($document->next_check_at, 'Sin idempotencia confirmada no se reintenta solo.');

        // Ya emitido o no: un nuevo issue() no hace nada mientras esté incierto.
        $this->inContext(fn () => app(ElectronicDocumentService::class)->issue($document));
        $this->assertSame(1, $calls);

        $released = $this->inContext(fn () => app(ElectronicDocumentService::class)->releaseUncertain($document, $this->admin));
        $this->assertSame(ElectronicStatus::Pending, $released->status);
    }

    public function test_configured_idempotency_header_is_sent_and_enables_auto_retry(): void
    {
        $this->setPrefs(['billing_idempotency_header' => 'Idempotency-Key']);
        Http::fake(["{$this->apiBase}/boletas" => Http::sequence()
            ->pushFailedConnection()
            ->push($this->ok(['id' => 7, 'serie' => 'B001', 'correlativo' => 5, 'sunat_status' => 'enviado']), 201)]);

        $sale = $this->boletaSale();
        $document = $this->document($sale);
        $this->assertSame(ElectronicStatus::Uncertain, $document->status);
        $this->assertNotNull($document->next_check_at);

        $this->travel(2)->minutes();
        $this->artisan(TrackElectronicDocuments::class)->assertSuccessful();

        $this->assertSame(ElectronicStatus::Registered, $document->fresh()?->status);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Idempotency-Key', $document->idempotency_key));
    }

    public function test_manual_send_mode_and_send_button(): void
    {
        $this->setPrefs(['auto_send' => false]);
        $this->fakeCreate('boletas', ['id' => 33, 'serie' => 'B001', 'correlativo' => 2, 'sunat_status' => 'pendiente']);

        $sale = $this->boletaSale();
        $document = $this->document($sale);
        Http::assertSent(fn (Request $r) => ($r->data()['enviar_automatico'] ?? null) === false);

        Http::fake(["{$this->apiBase}/boletas/33/enviar" => Http::response($this->ok(['id' => 33, 'serie' => 'B001', 'correlativo' => 2, 'sunat_status' => 'enviado']))]);
        $sent = $this->inContext(fn () => app(ElectronicDocumentService::class)->sendToSunat($document, $this->admin));

        $this->assertSame('enviado', $sent->sunat_status);
        $this->assertSame(ElectronicStatus::Registered, $sent->status);
    }

    public function test_boleta_summary_mode_sends_solo_registro(): void
    {
        $this->setPrefs(['boleta_send_mode' => 'resumen']);
        $this->fakeCreate('boletas', ['id' => 1, 'serie' => 'B001', 'correlativo' => 3, 'sunat_status' => 'pendiente']);

        $this->boletaSale();

        Http::assertSent(fn (Request $r) => ($r->data()['solo_registro'] ?? null) === true && ! isset($r->data()['enviar_automatico']));
    }

    public function test_factura_credit_payload_and_discount_modes(): void
    {
        $this->fakeCreate('facturas', ['id' => 2, 'serie' => 'F001', 'correlativo' => 10, 'sunat_status' => 'enviado']);
        $product = $this->product();
        $this->withStock($product, '20');

        $this->confirm($this->saleData($product, '10', [
            'document_kind' => DocumentKind::Invoice,
            'customer_id' => $this->rucCustomer->id,
            'payment_condition' => PaymentCondition::Credit,
            'items' => [['product_id' => $product->id, 'quantity' => '10', 'unit_price' => null, 'discount' => '4']],
            'installments' => [
                ['due_date' => now()->addDays(30)->toDateString(), 'amount' => '48.00'],
                ['due_date' => now()->addDays(60)->toDateString(), 'amount' => '48.00'],
            ],
        ]));

        Http::assertSent(function (Request $r): bool {
            $body = $r->data();

            return str_ends_with($r->url(), '/facturas')
                && $body['forma_pago'] === 'Credito'
                && $body['fecha_vencimiento'] === now()->addDays(60)->toDateString()
                && $body['cuotas'] === [
                    ['monto' => 48, 'fecha_pago' => now()->addDays(30)->toDateString()],
                    ['monto' => 48, 'fecha_pago' => now()->addDays(60)->toDateString()],
                ]
                // Precio efectivo: (100 − 4) / 10.
                && $body['items'][0]['precio_unitario'] === 9.6
                && ! isset($body['items'][0]['descuentos'])
                && $body['cliente']['tipo_doc'] === '6';
        });

        $this->setPrefs(['billing_discount_mode' => 'descuento_linea']);
        $this->fakeCreate('facturas', ['id' => 3, 'serie' => 'F001', 'correlativo' => 11, 'sunat_status' => 'enviado']);
        $this->openSession();
        $this->confirm($this->saleData($product, '1', [
            'document_kind' => DocumentKind::Invoice,
            'customer_id' => $this->rucCustomer->id,
            'items' => [['product_id' => $product->id, 'quantity' => '1', 'unit_price' => null, 'discount' => '1']],
            'payments' => $this->cashPayment('9.00'),
        ]));

        Http::assertSent(fn (Request $r) => ($r->data()['items'][0]['descuentos'] ?? null) === [['cod_tipo' => '00', 'monto' => 1]]
            && $r->data()['items'][0]['precio_unitario'] === 10);
    }

    public function test_sale_without_series_is_blocked(): void
    {
        $product = $this->product();
        $this->withStock($product, '5');
        $this->openSession();
        $this->inContext(fn () => DocumentSeries::query()->update(['is_active' => false]));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('no tiene una serie activa de Boleta');
        $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
    }

    public function test_void_depends_on_document_status(): void
    {
        $this->setPrefs(['billing_enabled' => false]);
        $sale = $this->boletaSale();

        // Por emitir: se anula en local junto con el comprobante.
        $this->inContext(fn () => app(VoidSaleAction::class)->execute($this->admin, $sale, 'Error de cobro'));
        $this->assertSame(ElectronicStatus::Voided, $this->document($sale)->status);

        // Aceptado: ya no se anula en local.
        $this->setPrefs(['billing_enabled' => true]);
        $this->fakeCreate('boletas', ['id' => 70, 'serie' => 'B001', 'correlativo' => 9, 'sunat_status' => 'aceptado']);
        Http::fake(["{$this->apiBase}/boletas/70/*" => Http::response('x', 200, ['Content-Type' => 'application/octet-stream'])]);
        $product = $this->product('P-2');
        $this->withStock($product, '5');
        $accepted = $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
        $this->assertSame(ElectronicStatus::Accepted, $this->document($accepted)->status);

        $this->expectException(ValidationException::class);
        $this->inContext(fn () => app(VoidSaleAction::class)->execute($this->admin, $accepted, 'Intento'));
    }

    public function test_documents_pages_actions_and_permissions(): void
    {
        Http::fake([
            "{$this->apiBase}/boletas" => Http::sequence()
                ->push(['estado' => 'error', 'mensaje' => 'Serie no válida', 'errores' => ['serie' => ['No existe']]], 422)
                ->push($this->ok(['id' => 88, 'serie' => 'B001', 'correlativo' => 4, 'sunat_status' => 'aceptado']), 201),
            "{$this->apiBase}/boletas/88/*" => Http::response('archivo', 200, ['Content-Type' => 'application/pdf']),
        ]);
        $sale = $this->boletaSale();
        $document = $this->document($sale);

        $this->actingAs($this->admin)->get('/comprobantes?status=con_problemas')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('billing/index')->has('documents.data', 1));

        $this->actingAs($this->admin)->get("/comprobantes/{$document->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('billing/show')
                ->where('document.status', 'error_validacion')
                ->where('can.issue', true)
                ->where('can.download', false)
                ->has('document.logs', 3));

        $this->actingAs($this->admin)->get("/ventas/{$sale->id}")
            ->assertInertia(fn ($page) => $page->where('document.id', $document->id));

        // Reintento desde la pantalla (ahora la API acepta).
        $this->actingAs($this->admin)->post("/comprobantes/{$document->id}/emitir")->assertSessionHasNoErrors();
        $this->assertSame(ElectronicStatus::Accepted, $document->fresh()?->status);

        // Descarga de un PDF en otro formato (bajo demanda) y de un tipo no permitido.
        $this->actingAs($this->admin)->get("/comprobantes/{$document->id}/archivos/pdf_a4")->assertOk()->assertDownload();
        $this->actingAs($this->admin)->get("/comprobantes/{$document->id}/archivos/../../.env")->assertNotFound();
        $this->actingAs($this->admin)->get("/comprobantes/{$document->id}/archivos/exe")->assertSessionHasErrors('kind');

        // El cajero ve comprobantes, pero no libera inciertos.
        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->actingAs($cashier)->get('/comprobantes')->assertOk();
        $this->actingAs($cashier)->post("/comprobantes/{$document->id}/liberar")->assertForbidden();

        // Otra empresa no lo ve.
        $this->actingAs($this->companyUser())->get("/comprobantes/{$document->id}")->assertNotFound();
    }

    public function test_sale_note_has_no_electronic_document(): void
    {
        $product = $this->product();
        $this->withStock($product, '5');
        $this->openSession();

        $sale = $this->confirm($this->saleData($product, '1', ['document_kind' => DocumentKind::SaleNote, 'payments' => $this->cashPayment('10.00')]));

        $this->assertSame(0, $this->inContext(fn () => ElectronicDocument::query()->count()));
        $this->assertSame(DocumentStatus::NotApplicable, $sale->document_status);
        Http::assertNothingSent();
    }
}
