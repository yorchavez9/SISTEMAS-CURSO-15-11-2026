<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\DocumentFile;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Services\FileRecoveryService;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Sales\Enums\DocumentKind;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

/**
 * Ensayo de recuperación (docs/analisis/11 §1): se pierden o alteran
 * archivos locales y se recuperan de la API o, para el CDR, de SUNAT.
 */
class FileRecoveryTest extends SalesTestCase
{
    use FakesSunatApi;

    private bool $apiHasCdr = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->connectIntegration($this->company);
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true]));

        Http::fake([
            "{$this->apiBase}/facturas" => Http::response($this->ok(['id' => 31, 'serie' => 'F001', 'correlativo' => 9, 'sunat_status' => 'aceptado']), 201),
            "{$this->apiBase}/facturas/31" => Http::response($this->ok(['id' => 31, 'serie' => 'F001', 'correlativo' => 9, 'sunat_status' => 'aceptado'])),
            "{$this->apiBase}/facturas/31/xml" => Http::response('<xml>original</xml>', 200, ['Content-Type' => 'application/xml']),
            "{$this->apiBase}/facturas/31/pdf*" => Http::response('%PDF original', 200, ['Content-Type' => 'application/pdf']),
            "{$this->apiBase}/facturas/31/cdr" => fn () => $this->apiHasCdr
                ? Http::response('PK cdr de la api', 200, ['Content-Type' => 'application/zip'])
                : Http::response(['estado' => 'error', 'mensaje' => 'CDR no disponible'], 404),
            "{$this->apiBase}/consultar-cdr" => Http::response('PK cdr archivado en sunat', 200, ['Content-Type' => 'application/zip']),
        ]);
    }

    private function acceptedInvoice(): ElectronicDocument
    {
        $product = $this->product('REC-1');
        $this->withStock($product, '5');
        $this->openSession();
        $sale = $this->confirm($this->saleData($product, '1', [
            'document_kind' => DocumentKind::Invoice, 'customer_id' => $this->rucCustomer->id, 'payments' => $this->cashPayment('10.00'),
        ]));
        $document = $this->inContext(fn () => ElectronicDocument::query()->where('source_id', $sale->id)->firstOrFail());
        if ($document->status !== ElectronicStatus::Accepted) {
            $this->actingAs($this->admin)->post("/comprobantes/{$document->id}/consultar");
        }
        $document = $document->fresh() ?? $document;
        $this->assertSame(ElectronicStatus::Accepted, $document->status);
        $this->assertSame(3, $this->files($document)->count(), 'XML, CDR y PDF guardados al aceptarse.');

        return $document;
    }

    /**
     * @return Collection<string, DocumentFile>
     */
    private function files(ElectronicDocument $document)
    {
        return $this->inContext(fn () => DocumentFile::query()->where('electronic_document_id', $document->id)->get()->keyBy('kind'));
    }

    public function test_lost_and_tampered_files_are_recovered_in_bulk(): void
    {
        $document = $this->acceptedInvoice();
        $files = $this->files($document);
        $pdfKind = (string) $files->keys()->first(fn ($k) => str_starts_with((string) $k, 'pdf_'));

        // Daños: XML borrado del disco, PDF alterado, CDR perdido y la API ya no lo entrega.
        Storage::disk('local')->delete($files['xml']->path);
        Storage::disk('local')->put($files[$pdfKind]->path, '%PDF manipulado');
        Storage::disk('local')->delete($files['cdr']->path);
        $this->apiHasCdr = false;

        $this->artisan('billing:recover-files --dry-run')
            ->expectsOutputToContain('archivos con problema: 3 · recuperados: 0')
            ->assertSuccessful();
        Storage::disk('local')->assertMissing($files['xml']->path);

        $this->artisan('billing:recover-files')
            ->expectsOutputToContain('archivos con problema: 3 · recuperados: 3 · sin recuperar: 0')
            ->assertSuccessful();

        $after = $this->files($document);
        $this->assertSame('<xml>original</xml>', Storage::disk('local')->get($after['xml']->path));
        $this->assertSame('%PDF original', Storage::disk('local')->get($after[$pdfKind]->path));
        $this->assertSame('PK cdr archivado en sunat', Storage::disk('local')->get($after['cdr']->path), 'El CDR salió de SUNAT (consultar-cdr).');
        foreach ($after as $file) {
            $this->assertSame(hash('sha256', (string) Storage::disk('local')->get($file->path)), $file->sha256);
        }
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/consultar-cdr'));

        // Ya sano: una segunda pasada no descarga nada.
        $this->artisan('billing:recover-files')->expectsOutputToContain('archivos con problema: 0')->assertSuccessful();
        $this->assertStringContainsString('falta en el disco', (string) json_encode($this->inContext(fn () => $document->logs()->pluck('message'))));
    }

    public function test_documents_never_accepted_or_sent_by_summary_do_not_demand_a_cdr(): void
    {
        $document = $this->acceptedInvoice();
        $recovery = app(FileRecoveryService::class);

        $document->forceFill(['send_mode' => 'resumen'])->save();
        $this->assertArrayNotHasKey('cdr', $this->inContext(fn () => $recovery->expected($document)));
        $this->assertArrayHasKey('xml', $this->inContext(fn () => $recovery->expected($document)));

        $document->forceFill(['status' => ElectronicStatus::Voided, 'accepted_at' => null])->save();
        $this->assertSame([], $this->inContext(fn () => $recovery->expected($document)));
    }

    public function test_download_button_recovers_a_file_deleted_from_disk(): void
    {
        $document = $this->acceptedInvoice();
        $xml = $this->files($document)['xml'];
        Storage::disk('local')->delete($xml->path);

        $this->actingAs($this->admin)->get("/comprobantes/{$document->id}/archivos/xml")
            ->assertOk()
            ->assertDownload();
        Storage::disk('local')->assertExists($xml->path);
    }
}
