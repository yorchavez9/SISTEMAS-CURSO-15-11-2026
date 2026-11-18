<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Security\SystemRole;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

/**
 * Envío a SUNAT elegido al cobrar, como la colección: boleta individual,
 * resumen diario (solo_registro) o manual (enviar_automatico = false);
 * factura directa o manual. Por defecto, automático.
 */
class SendModeChoiceTest extends SalesTestCase
{
    use FakesSunatApi;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->connectIntegration($this->company);
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true]));

        $created = function (Request $r, string $serie) {
            $waits = ($r->data()['enviar_automatico'] ?? true) === false || ($r->data()['solo_registro'] ?? false) === true;

            return Http::response($this->ok(['id' => 900, 'serie' => $serie, 'correlativo' => 1, 'sunat' => ['estado' => $waits ? 'pendiente' : 'aceptado']]), 201);
        };
        Http::fake([
            "{$this->apiBase}/boletas" => fn (Request $r) => $created($r, 'B001'),
            "{$this->apiBase}/facturas" => fn (Request $r) => $created($r, 'F001'),
            "{$this->apiBase}/*" => Http::response('archivo', 200, ['Content-Type' => 'application/octet-stream']),
        ]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function sell(string $kind, ?string $sendMode)
    {
        $product = $this->product('SM-'.Str::random(5));
        $this->withStock($product, '5');
        if ($this->inContext(fn () => CashSession::query()->where('status', 'abierta')->doesntExist())) {
            $this->openSession();
        }

        return $this->actingAs($this->admin)->post('/ventas', array_filter([
            'idempotency_key' => (string) Str::uuid(),
            'document_kind' => $kind,
            'customer_id' => $kind === 'factura' ? $this->rucCustomer->id : $this->finalConsumer->id,
            'payment_condition' => 'contado',
            'items' => [['product_id' => $product->id, 'quantity' => '1']],
            'payments' => [['payment_method_id' => $this->cashMethod()->id, 'amount' => '10.00', 'received_amount' => null]],
            'send_mode' => $sendMode,
        ], fn ($v) => $v !== null));
    }

    private function lastPost(string $resource): array
    {
        $posts = Http::recorded(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), "/{$resource}"));

        return $posts->last()[0]->data();
    }

    private function document(): ElectronicDocument
    {
        return $this->inContext(fn () => ElectronicDocument::query()->latest('id')->firstOrFail());
    }

    public function test_receipt_manual_is_registered_ready_to_send_and_the_preview_says_so(): void
    {
        $this->sell('boleta', 'manual')->assertSessionHasNoErrors();

        $this->assertFalse($this->lastPost('boletas')['enviar_automatico']);
        $document = $this->document();
        $this->assertSame('manual', $document->send_mode);
        $this->assertSame(ElectronicStatus::Registered, $document->status);
        $this->assertSame('pendiente', $document->sunat_status);
        // No se consulta a SUNAT: el comprobante espera a que lo envíen.
        Http::assertNotSent(fn (Request $r) => $r->method() === 'GET' && str_ends_with($r->url(), '/boletas/900'));

        $preview = session(SessionKey::FLASH_DATA)['sale']['document'];
        $this->assertTrue($preview['final']);
        $this->assertSame('Envío manual pendiente', $preview['status_label']);
        $this->assertStringContainsString('Enviar a SUNAT', (string) $preview['message']);
    }

    public function test_receipt_daily_summary_uses_solo_registro(): void
    {
        $this->sell('boleta', 'resumen')->assertSessionHasNoErrors();

        $this->assertTrue($this->lastPost('boletas')['solo_registro']);
        $this->assertSame('resumen', $this->document()->send_mode);
        $this->assertSame('En resumen diario', session(SessionKey::FLASH_DATA)['sale']['document']['status_label']);
    }

    public function test_invoice_direct_by_default_and_manual_on_request(): void
    {
        $this->sell('factura', null)->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('enviar_automatico', $this->lastPost('facturas'));
        $this->assertSame('automatico', $this->document()->send_mode);
        $this->assertSame(ElectronicStatus::Accepted, $this->document()->status);

        $this->sell('factura', 'manual')->assertSessionHasNoErrors();
        $this->assertFalse($this->lastPost('facturas')['enviar_automatico']);
        $this->assertSame('manual', $this->document()->send_mode);
    }

    public function test_daily_summary_is_only_for_receipts(): void
    {
        $this->sell('factura', 'resumen')->assertSessionHasErrors('send_mode');
        Http::assertNothingSent();
    }

    public function test_choice_is_ignored_when_the_company_disables_it(): void
    {
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_pos_send_mode_choice' => false]));

        $this->sell('boleta', 'manual')->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey('enviar_automatico', $this->lastPost('boletas'));
        $this->assertSame('automatico', $this->document()->send_mode);
    }

    public function test_list_offers_each_document_its_own_actions(): void
    {
        $this->sell('boleta', 'manual')->assertSessionHasNoErrors();
        $manual = $this->document();
        $this->sell('factura', null)->assertSessionHasNoErrors();
        $accepted = $this->document();

        $row = function (array $rows, int $id): array {
            return collect($rows)->firstWhere('id', $id) ?? [];
        };

        $this->actingAs($this->admin)->get('/comprobantes')->assertOk()
            ->assertInertia(function (Assert $p) use ($row, $manual, $accepted) {
                $rows = $p->toArray()['props']['documents']['data'];
                $m = $row($rows, $manual->id);
                $this->assertTrue($m['can']['send'], 'Manual pendiente: «Enviar a SUNAT».');
                $this->assertFalse($m['can']['void']);
                $this->assertFalse($m['files']['cdr']);
                $this->assertTrue($m['files']['pdf']);
                $this->assertSame('manual', $m['send_mode']);

                $a = $row($rows, $accepted->id);
                $this->assertFalse($a['can']['send']);
                $this->assertTrue($a['can']['credit_note']);
                $this->assertTrue($a['can']['debit_note']);
                $this->assertTrue($a['can']['void']);
                $this->assertTrue($a['files']['cdr']);
                $this->assertArrayHasKey('ticket-80', $p->toArray()['props']['pdfFormats']);
            });

        // Sin permisos de anular ni de notas, el menú no los ofrece.
        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->actingAs($cashier)->get('/comprobantes')
            ->assertInertia(function (Assert $p) use ($row, $accepted) {
                $a = $row($p->toArray()['props']['documents']['data'], $accepted->id);
                $this->assertFalse($a['can']['void']);
                $this->assertFalse($a['can']['credit_note']);
            });
    }

    public function test_pos_offers_the_company_defaults(): void
    {
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['boleta_send_mode' => 'resumen']));

        $this->actingAs($this->admin)->get('/ventas/pos')
            ->assertInertia(fn (Assert $p) => $p->where('settings.send_mode_choice', true)
                ->where('settings.default_send_mode.boleta', 'resumen')
                ->where('settings.default_send_mode.factura', 'automatico')
                ->etc());
    }
}
