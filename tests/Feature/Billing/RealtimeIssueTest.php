<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Jobs\IssueElectronicDocumentJob;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Services\ElectronicDocumentService;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Sales\Enums\DocumentKind;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

/**
 * Emisión en tiempo real, como trabaja la API real: el POST registra
 * («enviado») y la API envía a SUNAT segundos después; el GET da el final.
 */
class RealtimeIssueTest extends SalesTestCase
{
    use FakesSunatApi;

    private int $getsUntilAccepted = 2;

    /** El ID pasa a apuntar a otro comprobante (p. ej. otra cuenta). */
    private bool $otherDocument = false;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->connectIntegration($this->company);
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true]));

        Http::fake([
            "{$this->apiBase}/boletas" => Http::response($this->ok(['id' => 645, 'serie' => 'B001', 'correlativo' => 334, 'sunat' => ['estado' => 'enviado']]), 201),
            // Forma real del GET (15/11/2026): estado dentro de «sunat», total en «totales».
            "{$this->apiBase}/boletas/645" => function () {
                if ($this->otherDocument) {
                    return Http::response($this->ok(['id' => 645, 'serie' => 'B900', 'correlativo' => 7, 'sunat' => ['estado' => 'aceptado']]));
                }
                $estado = --$this->getsUntilAccepted <= 0 ? 'aceptado' : 'enviado';

                return Http::response($this->ok(['id' => 645, 'serie' => 'B001', 'correlativo' => 334, 'totales' => ['total' => 10],
                    'sunat' => ['estado' => $estado, 'codigo' => $estado === 'aceptado' ? '0' : null, 'descripcion' => $estado === 'aceptado' ? 'La Boleta numero B001-334, ha sido aceptada' : null]]));
            },
            "{$this->apiBase}/boletas/645/*" => Http::response('x', 200, ['Content-Type' => 'application/octet-stream']),
        ]);
    }

    private function sell(): ElectronicDocument
    {
        $product = $this->product('RT-1');
        $this->withStock($product, '5');
        $this->openSession();
        $sale = $this->confirm($this->saleData($product, '1', ['document_kind' => DocumentKind::Receipt, 'payments' => $this->cashPayment('10.00')]));

        return $this->inContext(fn () => ElectronicDocument::query()->where('source_id', $sale->id)->firstOrFail());
    }

    public function test_sale_returns_with_the_final_sunat_status_without_a_queue(): void
    {
        // Cola real (no síncrona): si algo se encolara, quedaría en «jobs».
        config(['queue.default' => 'database']);

        $document = $this->sell();

        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame(ElectronicStatus::Accepted, $document->status);
        $this->assertSame('0', $document->sunat_code);
        $this->assertSame('B001', $document->series);
        $this->assertSame(334, $document->number);
        $this->assertFalse($document->totals_mismatch);
        Http::assertSentCount(1 + 2 + 3); // POST, 2 consultas, 3 archivos
        Sleep::assertSleptTimes(2);
    }

    public function test_waits_at_most_the_configured_time(): void
    {
        $this->getsUntilAccepted = 99;
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_realtime_wait_seconds' => 6, 'billing_realtime_poll_seconds' => 2]));

        $document = $this->sell();

        // 6 s / 2 s = 3 consultas; sigue «registrado» para la consulta programada.
        $this->assertSame(ElectronicStatus::Registered, $document->status);
        Http::assertSentCount(1 + 3);
        Sleep::assertSleptTimes(3);
    }

    public function test_queue_mode_when_realtime_is_off(): void
    {
        Queue::fake();
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_realtime' => false]));

        $document = $this->sell();

        Queue::assertPushed(IssueElectronicDocumentJob::class);
        $this->assertSame(ElectronicStatus::Pending, $document->status);
        Http::assertNothingSent();
    }

    public function test_a_different_document_returned_by_the_api_is_never_applied(): void
    {
        $this->getsUntilAccepted = 99;
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_realtime_wait_seconds' => 0]));
        $document = $this->sell();
        $this->assertSame(ElectronicStatus::Registered, $document->status);

        // El ID 645 pasa a apuntar a otro comprobante (p. ej. cuenta distinta).
        $this->otherDocument = true;
        $this->inContext(fn () => app(ElectronicDocumentService::class)->refresh($document));

        $document = $this->inContext(fn () => $document->fresh()) ?? $document;
        $this->assertSame(ElectronicStatus::NeedsReview, $document->status);
        $this->assertSame('B001', $document->series);
        $this->assertSame(334, $document->number);
        $this->assertNull($document->next_check_at);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/boletas/645'));
    }
}
