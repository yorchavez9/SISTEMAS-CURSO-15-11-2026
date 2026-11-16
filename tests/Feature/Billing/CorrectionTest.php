<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Services\ElectronicDocumentService;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Customers\Models\Customer;
use App\Domain\Sales\Actions\VoidSaleAction;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\DocumentStatus;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Sale;
use App\Domain\Security\SystemRole;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

class CorrectionTest extends SalesTestCase
{
    use FakesSunatApi;

    private int $productSeq = 1;

    /** Lo que responde la API al crear: rechazado por defecto. */
    private string $createOutcome = 'rechazado';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->connectIntegration($this->company);
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true]));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function fakeApi(array $extra = []): void
    {
        Http::fake($extra + [
            "{$this->apiBase}/facturas" => fn () => Http::response($this->ok(['id' => 41, 'serie' => 'F001', 'correlativo' => 9, 'sunat_status' => $this->createOutcome, 'sunat_codigo' => '2800', 'sunat_mensaje' => 'El dato ingresado en el tipo de documento de identidad del receptor no es válido']), 201),
            "{$this->apiBase}/boletas" => fn () => Http::response($this->ok(['id' => 42, 'serie' => 'B001', 'correlativo' => 9, 'sunat_status' => $this->createOutcome, 'sunat_mensaje' => 'Rechazada']), 201),
            "{$this->apiBase}/facturas/41" => Http::response($this->ok(['id' => 41, 'serie' => 'F001', 'correlativo' => 9, 'sunat_status' => 'enviado'])),
            "{$this->apiBase}/boletas/42" => fn (Request $r) => $r->method() === 'DELETE'
                ? Http::response($this->ok(null))
                : Http::response($this->ok(['id' => 42, 'serie' => 'B001', 'correlativo' => 9, 'sunat_status' => 'enviado'])),
            "{$this->apiBase}/*" => Http::response('x', 200, ['Content-Type' => 'application/octet-stream']),
        ]);
    }

    private function sale(DocumentKind $kind = DocumentKind::Invoice): Sale
    {
        $product = $this->product('C-'.$this->productSeq++);
        $this->withStock($product, '10');

        if ($this->inContext(fn () => app(CashSessionService::class)->currentFor($this->admin)) === null) {
            $this->openSession();
        }

        return $this->confirm($this->saleData($product, '1', [
            'document_kind' => $kind,
            'customer_id' => $kind === DocumentKind::Invoice ? $this->rucCustomer->id : $this->dniCustomer->id,
            'payments' => $this->cashPayment('10.00'),
        ]));
    }

    private function doc(Sale $sale): ElectronicDocument
    {
        return $this->inContext(fn () => ElectronicDocument::query()->with('items')->where('source_id', $sale->id)->firstOrFail());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(ElectronicDocument $doc, array $overrides = []): array
    {
        return array_replace_recursive([
            'customer' => ['doc_type' => $doc->customer_doc_type, 'doc_number' => $doc->customer_doc_number, 'name' => $doc->customer_name, 'address' => $doc->customer_address],
            'items' => $doc->items->map(fn ($i) => ['id' => $i->id, 'description' => $i->description, 'unit_code' => $i->unit_code, 'code' => $i->code, 'sunat_product_code' => $i->sunat_product_code])->all(),
        ], $overrides);
    }

    public function test_rejected_invoice_is_corrected_with_put_of_changed_sections_only(): void
    {
        $this->fakeApi();
        $sale = $this->sale();
        $doc = $this->doc($sale);
        $this->assertSame(ElectronicStatus::Rejected, $doc->status);
        $this->assertSame(DocumentStatus::Failed, $sale->fresh()?->document_status);

        $this->actingAs($this->admin)->put("/comprobantes/{$doc->id}/corregir", $this->payload($doc, [
            'customer' => ['doc_number' => '20131312955', 'name' => 'empresa corregida sac'],
            'items' => [0 => ['description' => 'Producto corregido']],
        ]))->assertRedirect("/comprobantes/{$doc->id}")->assertSessionHasNoErrors();

        Http::assertSent(function (Request $r): bool {
            return $r->method() === 'PUT' && str_ends_with($r->url(), '/facturas/41')
                && array_keys($r->data()) === ['cliente', 'items']
                && $r->data()['cliente'] === ['tipo_doc' => '6', 'num_doc' => '20131312955', 'razon_social' => 'EMPRESA CORREGIDA SAC']
                && $r->data()['items'][0]['descripcion'] === 'Producto corregido'
                && $r->data()['items'][0]['precio_unitario'] === 10;
        });

        $fresh = $doc->fresh();
        $this->assertSame(ElectronicStatus::Registered, $fresh?->status);
        $this->assertSame(1, $fresh?->revision);
        $this->assertSame('EMPRESA CORREGIDA SAC', $fresh?->customer_name);
        $this->assertNotNull($fresh?->next_check_at);

        // Preferencia por defecto: el maestro de clientes y la venta también se corrigen.
        $master = $this->inContext(fn () => Customer::query()->where('document_number', '20131312955')->firstOrFail());
        $this->assertSame('EMPRESA CORREGIDA SAC', $master->name);
        $this->assertSame($master->id, $sale->fresh()?->customer_id);
    }

    public function test_boleta_and_note_send_only_their_sections_and_rules(): void
    {
        $this->fakeApi();
        $boleta = $this->doc($this->sale(DocumentKind::Receipt));

        $this->inContext(fn () => app(ElectronicDocumentService::class)->correct($boleta, $this->admin, [
            'customer' => ['doc_type' => '1', 'doc_number' => '12345678', 'name' => 'Cliente Corregido', 'address' => null],
        ]));
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->data() === ['cliente' => ['tipo_doc' => '1', 'num_doc' => '12345678', 'razon_social' => 'CLIENTE CORREGIDO']]);

        // Factura: el cliente debe tener RUC.
        $invoice = $this->doc($this->sale());
        try {
            $this->inContext(fn () => app(ElectronicDocumentService::class)->correct($invoice, $this->admin, [
                'customer' => ['doc_type' => '1', 'doc_number' => '12345678', 'name' => 'X', 'address' => null],
            ]));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer.doc_type', $e->errors());
        }

        // Sin cambios no se envía nada.
        try {
            $this->inContext(fn () => app(ElectronicDocumentService::class)->correct($invoice, $this->admin, $this->payload($invoice)));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('document', $e->errors());
        }
    }

    public function test_validation_error_is_reissued_with_post_and_never_posts_twice(): void
    {
        $calls = 0;
        Http::fake([
            "{$this->apiBase}/facturas" => function () use (&$calls) {
                $calls++;

                return $calls === 1
                    ? Http::response(['estado' => 'error', 'mensaje' => 'Razón social inválida', 'errores' => ['cliente.razon_social' => ['Inválida']]], 422)
                    : Http::response($this->ok(['id' => 50, 'serie' => 'F001', 'correlativo' => 10, 'sunat_status' => 'enviado']), 201);
            },
        ]);
        $doc = $this->doc($this->sale());
        $this->assertSame(ElectronicStatus::ValidationError, $doc->status);

        $result = $this->inContext(fn () => app(ElectronicDocumentService::class)->correct($doc, $this->admin, $this->payload($doc, ['customer' => ['name' => 'NOMBRE VALIDO SAC']])));
        $this->assertSame(ElectronicStatus::Registered, $result->status);
        $this->assertSame(2, $calls);

        // Ya registrado: un nuevo issue() no vuelve a hacer POST.
        $result->forceFill(['status' => ElectronicStatus::ValidationError])->save();
        $this->inContext(fn () => app(ElectronicDocumentService::class)->issue($result));
        $this->assertSame(2, $calls);
    }

    public function test_failed_put_keeps_document_rejected(): void
    {
        $this->fakeApi(["{$this->apiBase}/facturas/41" => Http::response(['estado' => 'error', 'mensaje' => 'El comprobante no se puede modificar'], 422)]);
        $doc = $this->doc($this->sale());

        $result = $this->inContext(fn () => app(ElectronicDocumentService::class)->correct($doc, $this->admin, $this->payload($doc, ['customer' => ['name' => 'OTRO NOMBRE SAC']])));

        $this->assertSame(ElectronicStatus::Rejected, $result->status);
        $this->assertSame('El comprobante no se puede modificar', $result->last_error);
    }

    public function test_customer_master_is_left_alone_when_preference_is_off(): void
    {
        $this->fakeApi();
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_correction_updates_customer' => false]));
        $sale = $this->sale();
        $doc = $this->doc($sale);

        $this->inContext(fn () => app(ElectronicDocumentService::class)->correct($doc, $this->admin, $this->payload($doc, ['customer' => ['name' => 'NOMBRE NUEVO SAC']])));

        $this->assertSame('CLIENTE SAC', $this->rucCustomer->fresh()?->name);
        $this->assertSame($this->rucCustomer->id, $sale->fresh()?->customer_id);
    }

    public function test_rejected_boleta_is_deleted_and_sale_can_be_voided(): void
    {
        $this->fakeApi();
        $sale = $this->sale(DocumentKind::Receipt);
        $boleta = $this->doc($sale);

        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->actingAs($cashier)->delete("/comprobantes/{$boleta->id}")->assertForbidden();

        $this->actingAs($this->admin)->delete("/comprobantes/{$boleta->id}")->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/boletas/42'));

        $this->assertSame(ElectronicStatus::Voided, $boleta->fresh()?->status);
        $this->assertSame(DocumentStatus::Voided, $sale->fresh()?->document_status);

        $this->inContext(fn () => app(VoidSaleAction::class)->execute($this->admin, $sale, 'Boleta eliminada'));
        $this->assertSame(SaleStatus::Voided, $sale->fresh()?->status);
    }

    public function test_accepted_boleta_cannot_be_deleted_nor_corrected(): void
    {
        $this->createOutcome = 'aceptado';
        $this->fakeApi();
        $boleta = $this->doc($this->sale(DocumentKind::Receipt));

        $this->actingAs($this->admin)->delete("/comprobantes/{$boleta->id}")->assertSessionHasErrors('document');
        $this->actingAs($this->admin)->get("/comprobantes/{$boleta->id}")
            ->assertInertia(fn (Assert $p) => $p->where('can.correct', false)->where('can.delete_receipt', false));
        $this->actingAs($this->admin)->get("/comprobantes/{$boleta->id}/corregir")
            ->assertInertia(fn (Assert $p) => $p->component('billing/correct')->where('correctable', false));
    }

    public function test_correction_page_permissions(): void
    {
        $this->fakeApi();
        $doc = $this->doc($this->sale());

        $this->actingAs($this->admin)->get("/comprobantes/{$doc->id}")->assertInertia(fn (Assert $p) => $p->where('can.correct', true));
        $this->actingAs($this->admin)->get("/comprobantes/{$doc->id}/corregir")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('correctable', true)->where('document.in_api', true));

        $seller = $this->companyUser(SystemRole::Seller, $this->company);
        $this->actingAs($seller)->get("/comprobantes/{$doc->id}/corregir")->assertForbidden();
        $this->actingAs($seller)->put("/comprobantes/{$doc->id}/corregir", $this->payload($doc))->assertForbidden();
    }
}
