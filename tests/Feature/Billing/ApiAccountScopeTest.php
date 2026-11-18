<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Settings\Preferences;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

/**
 * Al cambiar las credenciales a otra cuenta/servidor de la API (aunque sea
 * el mismo RUC), la tabla de comprobantes muestra solo los de la cuenta
 * conectada, y los anteriores no se consultan en el servidor equivocado.
 */
class ApiAccountScopeTest extends SalesTestCase
{
    use FakesSunatApi;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->connectIntegration($this->company);
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true]));

        Http::fake([
            "{$this->apiBase}/boletas" => Http::response($this->ok(['id' => 700, 'serie' => 'B001', 'correlativo' => 5, 'sunat' => ['estado' => 'aceptado', 'codigo' => '0']]), 201),
            "{$this->apiBase}/boletas/*" => Http::response($this->ok(['id' => 700, 'serie' => 'B001', 'correlativo' => 5, 'sunat' => ['estado' => 'aceptado', 'codigo' => '0']])),
        ]);
    }

    public function test_only_documents_of_the_connected_api_account_are_listed(): void
    {
        $product = $this->product('AC-1');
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

        $document = $this->inContext(fn () => ElectronicDocument::query()->latest('id')->firstOrFail());
        $this->assertSame((string) parse_url($this->apiBase, PHP_URL_HOST), $document->api_host);

        $this->actingAs($this->admin)->get('/comprobantes')->assertInertia(fn ($page) => $page->has('documents.data', 1));

        // Se conecta otra cuenta (otro servidor, mismo RUC).
        $this->inContext(fn () => ApiIntegration::query()->firstOrFail()->forceFill(['base_url' => 'https://otra-cuenta.example.com/api/v1'])->save());

        $this->actingAs($this->admin)->get('/comprobantes')->assertInertia(fn ($page) => $page->has('documents.data', 0));
        $this->assertTrue($this->inContext(fn () => $document->fresh()?->fromAnotherAccount()));

        // Consultar su estado no llama al servidor nuevo con un ID ajeno.
        Http::fake(['otra-cuenta.example.com/*' => fn () => $this->fail('No debe consultar el comprobante en otra cuenta.')]);
        $this->actingAs($this->admin)->post("/comprobantes/{$document->id}/consultar");
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'otra-cuenta.example.com'));

        // Al volver a la cuenta original, reaparece.
        $this->inContext(fn () => ApiIntegration::query()->firstOrFail()->forceFill(['base_url' => $this->apiBase])->save());
        $this->actingAs($this->admin)->get('/comprobantes')->assertInertia(fn ($page) => $page->has('documents.data', 1));
    }
}
