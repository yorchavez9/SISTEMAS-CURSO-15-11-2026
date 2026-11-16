<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\CpeVerification;
use App\Domain\Billing\Models\DocumentFile;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\WebhookEvent;
use App\Domain\Billing\Services\VerificationService;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Security\SystemRole;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

class VerificationAndWebhookTest extends SalesTestCase
{
    use FakesSunatApi;

    private string $cpeCode = '1';

    private string $remoteStatus = 'enviado';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->connectIntegration($this->company);
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true]));

        Http::fake([
            "{$this->apiBase}/facturas" => Http::response($this->ok(['id' => 31, 'serie' => 'F001', 'correlativo' => 77, 'sunat_status' => 'enviado']), 201),
            "{$this->apiBase}/facturas/31" => fn () => Http::response($this->ok(['id' => 31, 'serie' => 'F001', 'correlativo' => 77, 'sunat_status' => $this->remoteStatus])),
            "{$this->apiBase}/consultar-cpe*" => fn () => Http::response($this->ok(['estado_cp' => $this->cpeCode, 'estado_cp_descripcion' => $this->cpeCode === '1' ? 'ACEPTADO' : 'NO EXISTE', 'estado_ruc' => '00'])),
            "{$this->apiBase}/consultar-cdr" => Http::response('PKcdr-archivado', 200, ['Content-Type' => 'application/zip']),
            "{$this->apiBase}/*" => Http::response('x', 200, ['Content-Type' => 'application/octet-stream']),
        ]);
    }

    private function invoice(): ElectronicDocument
    {
        $product = $this->product('W-'.random_int(1, 99999));
        $this->withStock($product, '5');
        $this->openSession();
        $sale = $this->confirm($this->saleData($product, '1', [
            'document_kind' => DocumentKind::Invoice,
            'customer_id' => $this->rucCustomer->id,
            'payments' => $this->cashPayment('10.00'),
        ]));

        return $this->inContext(fn () => ElectronicDocument::query()->where('source_id', $sale->id)->firstOrFail());
    }

    public function test_verification_resolves_a_document_needing_review(): void
    {
        $doc = $this->invoice();
        $doc->forceFill(['status' => ElectronicStatus::NeedsReview])->save();

        $this->actingAs($this->admin)->post("/comprobantes/{$doc->id}/verificar")->assertSessionHasNoErrors();

        Http::assertSent(function (Request $r) use ($doc): bool {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return str_contains($r->url(), '/consultar-cpe')
                && $q === ['ruc_emisor' => $this->company->ruc, 'tipo_doc' => '01', 'serie' => 'F001', 'correlativo' => '77', 'fecha_emision' => $doc->issue_date->toDateString(), 'monto_total' => '10.00'];
        });

        $this->assertSame(ElectronicStatus::Accepted, $doc->fresh()?->status);
        $verification = $this->inContext(fn () => CpeVerification::query()->firstOrFail());
        $this->assertSame('aceptado', $verification->status);
        $this->assertSame($doc->id, $verification->electronic_document_id);

        $this->actingAs($this->admin)->get("/comprobantes/{$doc->id}")
            ->assertInertia(fn (Assert $p) => $p->where('lastVerification.status', 'aceptado')->where('can.verify', true));
    }

    public function test_verification_does_not_change_status_when_preference_is_off(): void
    {
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_verify_updates_status' => false]));
        $doc = $this->invoice();
        $doc->forceFill(['status' => ElectronicStatus::NeedsReview])->save();

        $this->inContext(fn () => app(VerificationService::class)->verifyOwn($doc, $this->admin));

        $this->assertSame(ElectronicStatus::NeedsReview, $doc->fresh()?->status);
    }

    public function test_external_verification_and_validation(): void
    {
        $this->cpeCode = '0';

        $this->actingAs($this->admin)->post('/comprobantes/verificar', ['issuer_ruc' => '20100000000', 'document_type' => '01', 'series' => 'F001', 'number' => 1, 'issue_date' => now()->toDateString(), 'total' => '10'])
            ->assertSessionHasErrors('issuer_ruc');

        $this->actingAs($this->admin)->post('/comprobantes/verificar', ['issuer_ruc' => '20100070970', 'document_type' => '01', 'series' => 'F001', 'number' => 100, 'issue_date' => now()->toDateString(), 'total' => '590'])
            ->assertSessionHasNoErrors()->assertSessionHas('verification.status', 'no_existe');

        $this->actingAs($this->admin)->get('/comprobantes/verificar')
            ->assertInertia(fn (Assert $p) => $p->component('billing/verify')->has('history', 1)->where('history.0.own', false));
    }

    public function test_cdr_is_recovered_from_sunat(): void
    {
        $doc = $this->invoice();

        $this->actingAs($this->admin)->post("/comprobantes/{$doc->id}/recuperar-cdr")->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/consultar-cdr')
            && $r->data() === ['ruc_emisor' => $this->company->ruc, 'tipo_doc' => '01', 'serie' => 'F001', 'correlativo' => '77']);
        $file = $this->inContext(fn () => DocumentFile::query()->where('kind', 'cdr')->firstOrFail());
        $this->assertSame(hash('sha256', 'PKcdr-archivado'), $file->sha256);

        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->actingAs($cashier)->post("/comprobantes/{$doc->id}/recuperar-cdr")->assertForbidden();

        try {
            $pending = $doc->fresh() ?? $doc;
            $pending->forceFill(['number' => null])->save();
            $this->inContext(fn () => app(VerificationService::class)->recoverCdr($pending, $this->admin));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('document', $e->errors());
        }
    }

    public function test_webhook_is_token_protected_and_triggers_a_fresh_get(): void
    {
        $doc = $this->invoice();
        $this->assertSame(ElectronicStatus::Registered, $doc->status);

        // Solo quien administra la integración puede activarlo.
        $supervisor = $this->companyUser(SystemRole::Supervisor, $this->company);
        $this->actingAs($supervisor)->post('/configuracion/integracion/webhook')->assertForbidden();

        $this->actingAs($this->admin)->post('/configuracion/integracion/webhook')->assertSessionHas('webhook_url');
        $url = (string) session('webhook_url');
        $this->assertStringContainsString("/webhooks/sunat-api/{$this->company->uuid}/", $url);
        $integration = $this->inContext(fn () => ApiIntegration::query()->firstOrFail());
        $this->assertNotNull($integration->webhook_token_hash);
        $this->assertStringNotContainsString((string) $integration->webhook_token_hash, $url, 'Se guarda el hash, no el token.');

        $path = (string) parse_url($url, PHP_URL_PATH);

        // Token incorrecto.
        $this->postJson(preg_replace('#/[^/]+$#', '/'.str_repeat('a', 48), $path) ?? '', ['comprobante_id' => 31])->assertUnauthorized();

        // Aviso válido: el sistema vuelve a consultar con GET (fuente confiable).
        $this->remoteStatus = 'aceptado';
        $this->postJson($path, ['evento' => 'cualquier', 'datos' => ['comprobante_id' => 31]])->assertStatus(202);

        $event = $this->inContext(fn () => WebhookEvent::query()->firstOrFail());
        $this->assertNotNull($event->processed_at);
        $this->assertStringContainsString('Consultados: 1', (string) $event->result);
        $this->assertSame(ElectronicStatus::Accepted, $doc->fresh()?->status);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_ends_with($r->url(), '/facturas/31'));

        $this->actingAs($this->admin)->get('/configuracion/integracion')
            ->assertInertia(fn (Assert $p) => $p->where('integration.webhook.enabled', true)->where('integration.webhook.events', 1));

        // Desactivado: la URL deja de funcionar.
        $this->actingAs($this->admin)->delete('/configuracion/integracion/webhook')->assertSessionHasNoErrors();
        $this->postJson($path, ['comprobante_id' => 31])->assertUnauthorized();
    }

    public function test_unrecognized_webhook_refreshes_pending_documents(): void
    {
        $doc = $this->invoice();
        $this->remoteStatus = 'aceptado';
        $this->actingAs($this->admin)->post('/configuracion/integracion/webhook');
        $path = (string) parse_url((string) session('webhook_url'), PHP_URL_PATH);

        $this->postJson($path, ['algo' => 'desconocido'])->assertStatus(202);

        $this->assertSame(ElectronicStatus::Accepted, $doc->fresh()?->status);
        $this->assertStringContainsString('sin referencia', (string) $this->inContext(fn () => WebhookEvent::query()->value('result')));
    }
}
