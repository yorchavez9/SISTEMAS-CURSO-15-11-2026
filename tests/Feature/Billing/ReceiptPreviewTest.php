<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Company\Settings\Preferences;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Support\SessionKey;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

/**
 * Vista previa del POS: al confirmar, el resultado trae el comprobante
 * (estado, archivos) y el PDF se puede mostrar dentro de la página.
 */
class ReceiptPreviewTest extends SalesTestCase
{
    use FakesSunatApi;

    private bool $accepted = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->connectIntegration($this->company);
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true]));

        Http::fake([
            "{$this->apiBase}/boletas" => Http::response($this->ok(['id' => 700, 'serie' => 'B001', 'correlativo' => 5, 'sunat' => ['estado' => 'enviado']]), 201),
            "{$this->apiBase}/boletas/700" => fn () => Http::response($this->ok(['id' => 700, 'serie' => 'B001', 'correlativo' => 5,
                'sunat' => $this->accepted ? ['estado' => 'aceptado', 'codigo' => '0', 'descripcion' => 'La Boleta numero B001-5, ha sido aceptada'] : ['estado' => 'enviado']])),
            "{$this->apiBase}/boletas/700/pdf*" => Http::response('%PDF-1.4 boleta', 200, ['Content-Type' => 'application/pdf']),
            "{$this->apiBase}/boletas/700/*" => Http::response('archivo', 200, ['Content-Type' => 'application/octet-stream']),
        ]);
    }

    private function sell(): void
    {
        $product = $this->product('PV-1');
        $this->withStock($product, '5');
        $this->openSession();

        $this->actingAs($this->admin)->post('/ventas', [
            'idempotency_key' => (string) Str::uuid(),
            'document_kind' => 'boleta',
            'customer_id' => $this->finalConsumer->id,
            'payment_condition' => 'contado',
            'items' => [['product_id' => $product->id, 'quantity' => '1']],
            'payments' => [['payment_method_id' => $this->cashMethod()->id, 'amount' => '10.00', 'received_amount' => '20']],
        ])->assertSessionHasNoErrors();
    }

    private function document(): ElectronicDocument
    {
        return $this->inContext(fn () => ElectronicDocument::query()->latest('id')->firstOrFail());
    }

    public function test_sale_result_carries_the_issued_document_ready_to_show(): void
    {
        $this->sell();

        $sale = session(SessionKey::FLASH_DATA)['sale'] ?? null;
        $this->assertIsArray($sale, 'El resultado de la venta debe traer el comprobante.');

        $document = $sale['document'];
        $this->assertSame('B001-00000005', $document['number']);
        $this->assertSame('aceptado', $document['status']);
        $this->assertSame('success', $document['tone']);
        $this->assertTrue($document['final']);
        $this->assertSame(['pdf' => true, 'xml' => true, 'cdr' => true], $document['files']);
        $this->assertArrayHasKey('ticket-80', $document['pdf_formats']);
        $this->assertSame('La Boleta numero B001-5, ha sido aceptada', $document['message']);
    }

    public function test_pdf_can_be_embedded_only_by_this_site_and_downloads_stay_unembeddable(): void
    {
        $this->sell();
        $id = $this->document()->id;

        $inline = $this->actingAs($this->admin)->get("/comprobantes/{$id}/archivos/pdf_a4?inline=1")->assertOk();
        $this->assertStringStartsWith('inline', (string) $inline->headers->get('Content-Disposition'));
        $this->assertSame('SAMEORIGIN', $inline->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $inline->headers->get('Content-Security-Policy'));

        $download = $this->actingAs($this->admin)->get("/comprobantes/{$id}/archivos/pdf_a4")->assertOk();
        $this->assertStringStartsWith('attachment', (string) $download->headers->get('Content-Disposition'));
        $this->assertSame('DENY', $download->headers->get('X-Frame-Options'));
    }

    public function test_status_endpoint_asks_sunat_while_pending(): void
    {
        $this->accepted = false;
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_realtime_wait_seconds' => 0]));
        $this->sell();
        $id = $this->document()->id;
        $this->assertSame(ElectronicStatus::Registered, $this->document()->status);

        $this->actingAs($this->admin)->getJson("/comprobantes/{$id}/estado")
            ->assertOk()->assertJsonPath('status', 'registrado')->assertJsonPath('final', false)
            ->assertJsonPath('files.cdr', false);

        $this->accepted = true;
        Cache::flush(); // el intervalo mínimo entre consultas
        $this->actingAs($this->admin)->getJson("/comprobantes/{$id}/estado")
            ->assertOk()->assertJsonPath('status', 'aceptado')->assertJsonPath('final', true)
            ->assertJsonPath('files.cdr', true);
    }

    public function test_missing_file_inline_answers_a_clear_404(): void
    {
        $this->accepted = false;
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_realtime_wait_seconds' => 0]));
        $this->sell();
        $document = $this->document();
        $document->forceFill(['api_id' => null])->save();

        $this->actingAs($this->admin)->get("/comprobantes/{$document->id}/archivos/cdr?inline=1")
            ->assertNotFound()->assertSee('aún no está disponible');
    }
}
