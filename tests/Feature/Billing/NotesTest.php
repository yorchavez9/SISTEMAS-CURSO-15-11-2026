<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Services\ElectronicDocumentService;
use App\Domain\Billing\Services\NoteService;
use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Cash\Models\CashMovement;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Company\Enums\SeriesType;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Enums\PaymentStatus;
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

class NotesTest extends SalesTestCase
{
    use FakesSunatApi;

    private int $nextId = 100;

    private int $productSeq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->connectIntegration($this->company);
        $this->inContext(function () {
            $main = $this->main->establishment_id;
            foreach ([['FC01', SeriesType::CreditNote], ['BC01', SeriesType::CreditNote], ['FD01', SeriesType::DebitNote]] as [$series, $type]) {
                DocumentSeries::create(['establishment_id' => $main, 'document_type' => $type, 'series' => $series, 'is_default' => true, 'is_active' => true]);
            }
            app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true]);
        });

        // La API simulada acepta todo al crear; los archivos devuelven bytes.
        Http::fake([
            "{$this->apiBase}/facturas" => fn () => Http::response($this->ok(['id' => $this->nextId++, 'serie' => 'F001', 'correlativo' => 126, 'sunat_status' => 'aceptado']), 201),
            "{$this->apiBase}/boletas" => fn () => Http::response($this->ok(['id' => $this->nextId++, 'serie' => 'B001', 'correlativo' => 871, 'sunat_status' => 'aceptado']), 201),
            "{$this->apiBase}/notas-credito" => fn (Request $r) => Http::response($this->ok(['id' => $this->nextId++, 'serie' => $r->data()['serie'], 'correlativo' => 1, 'sunat_status' => 'aceptado']), 201),
            "{$this->apiBase}/notas-debito" => fn (Request $r) => Http::response($this->ok(['id' => $this->nextId++, 'serie' => $r->data()['serie'], 'correlativo' => 1, 'sunat_status' => 'aceptado']), 201),
            "{$this->apiBase}/*" => Http::response('archivo', 200, ['Content-Type' => 'application/octet-stream']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function acceptedSale(string $quantity = '3', array $overrides = [], string $cost = '4'): Sale
    {
        $product = $this->product('P-'.$this->productSeq++);
        $this->withStock($product, '10', $cost);

        if (($overrides['payment_condition'] ?? null) !== PaymentCondition::Credit) {
            $this->inContext(fn () => app(CashSessionService::class)->currentFor($this->admin)) ?? $this->openSession();
        }

        $total = number_format(10 * (float) $quantity, 2, '.', '');

        return $this->confirm($this->saleData($product, $quantity, array_merge([
            'document_kind' => DocumentKind::Invoice,
            'customer_id' => $this->rucCustomer->id,
            'payments' => $this->cashPayment($total),
        ], $overrides)));
    }

    private function documentOf(Sale $sale): ElectronicDocument
    {
        return $this->inContext(fn () => ElectronicDocument::query()->with('items')->where('source_id', $sale->id)->firstOrFail());
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function note(ElectronicDocument $affected, ElectronicDocumentType $type, string $reason, array $lines = [], ?string $refund = null): ElectronicDocument
    {
        return $this->inContext(function () use ($affected, $type, $reason, $lines, $refund) {
            $note = app(NoteService::class)->create($this->admin, $affected, $type, $reason, null, $lines, $type === ElectronicDocumentType::CreditNote ? ($refund ?? 'automatico') : null);
            app(ElectronicDocumentService::class)->issue($note, $this->admin);

            return $note->fresh() ?? $note;
        });
    }

    public function test_partial_return_restocks_at_original_cost_and_leaves_refund_pending(): void
    {
        $sale = $this->acceptedSale('3', cost: '4');
        $invoice = $this->documentOf($sale);
        $this->assertSame(ElectronicStatus::Accepted, $invoice->status);

        $note = $this->note($invoice, ElectronicDocumentType::CreditNote, '07', [
            ['source_item_id' => $invoice->items[0]->id, 'quantity' => '1', 'unit_price' => '10'],
        ]);

        Http::assertSent(function (Request $r): bool {
            $body = $r->data();

            return str_ends_with($r->url(), '/notas-credito')
                && $body['serie'] === 'FC01'
                && $body['doc_afectado_tipo'] === '01'
                && $body['doc_afectado_serie'] === 'F001'
                && $body['doc_afectado_correlativo'] === '126'
                && $body['cod_motivo'] === '07'
                && $body['des_motivo'] === 'Devolución por ítem'
                && $body['items'][0]['cantidad'] === 1
                && $body['items'][0]['precio_unitario'] === 10
                && $body['cliente']['tipo_doc'] === '6';
        });

        $this->assertSame(ElectronicStatus::Accepted, $note->status);
        $this->assertSame('10.00', $note->total);
        $this->assertNotNull($note->effects_applied_at);
        $this->assertSame('pendiente', $note->refund_status);
        $this->assertSame('10.00', $note->refund_amount);
        $this->assertSame(SaleStatus::PartiallyReturned, $sale->fresh()?->status);

        $product = $this->inContext(fn () => $sale->items()->firstOrFail()->product_id);
        $return = $this->inContext(fn () => StockMovement::query()->where('type', MovementType::SaleReturn)->where('product_id', $product)->firstOrFail());
        $this->assertSame('1.0000', $return->quantity);
        $this->assertSame('4.000000', $return->unit_cost);

        // La caja paga la devolución.
        $method = $this->cashMethod();
        $this->actingAs($this->admin)->post("/comprobantes/{$note->id}/devolucion", ['payment_method_id' => $method->id])->assertSessionHasNoErrors();
        $this->assertSame('pagado', $note->fresh()?->refund_status);
        $movement = $this->inContext(fn () => CashMovement::query()->where('type', CashMovementType::SaleRefund)->firstOrFail());
        $this->assertSame('-10.00', $movement->amount);

        // Ya no se puede pagar dos veces.
        $this->actingAs($this->admin)->post("/comprobantes/{$note->id}/devolucion", ['payment_method_id' => $method->id])->assertSessionHasErrors('refund');
    }

    public function test_quantity_and_amount_limits(): void
    {
        $sale = $this->acceptedSale('3');
        $invoice = $this->documentOf($sale);
        $itemId = $invoice->items[0]->id;

        $this->note($invoice, ElectronicDocumentType::CreditNote, '07', [['source_item_id' => $itemId, 'quantity' => '2', 'unit_price' => '10']]);

        try {
            $this->note($invoice, ElectronicDocumentType::CreditNote, '07', [['source_item_id' => $itemId, 'quantity' => '2', 'unit_price' => '10']]);
            $this->fail('Solo queda 1 unidad por devolver.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines.0.quantity', $e->errors());
        }

        try {
            $this->note($invoice, ElectronicDocumentType::CreditNote, '05', [['source_item_id' => $itemId, 'quantity' => '1', 'unit_price' => '11']]);
            $this->fail('El precio no supera el original.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines.0.unit_price', $e->errors());
        }

        try {
            $this->note($invoice, ElectronicDocumentType::CreditNote, '04', [['description' => 'Descuento', 'quantity' => '1', 'unit_price' => '10.01']]);
            $this->fail('Supera lo disponible (10.00).');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }

        try {
            $this->note($invoice, ElectronicDocumentType::CreditNote, '01');
            $this->fail('Con NC previas ya no cabe una anulación total.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason_code', $e->errors());
        }
    }

    public function test_total_cancellation_on_boleta_voids_sale_and_returns_all_stock(): void
    {
        $sale = $this->acceptedSale('2', ['document_kind' => DocumentKind::Receipt, 'customer_id' => $this->dniCustomer->id]);
        $boleta = $this->documentOf($sale);

        $note = $this->note($boleta, ElectronicDocumentType::CreditNote, '01', refund: 'efectivo');

        $this->assertSame('BC01', $note->series);
        $this->assertSame($boleta->total, $note->total);
        $this->assertSame(SaleStatus::Voided, $sale->fresh()?->status);
        $this->assertSame('20.00', $note->refund_amount);
        $this->assertSame('10.0000', $this->stock($this->main, $this->inContext(fn () => $sale->items()->firstOrFail()->product()->firstOrFail()))?->quantity);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/notas-credito') && $r->data()['doc_afectado_tipo'] === '03');
    }

    public function test_credit_note_reduces_debt_first_on_credit_sale(): void
    {
        $sale = $this->acceptedSale('5', [
            'payment_condition' => PaymentCondition::Credit,
            'payments' => [],
            'installments' => [['due_date' => now()->addDays(30)->toDateString(), 'amount' => '50.00']],
        ]);
        $invoice = $this->documentOf($sale);

        $note = $this->note($invoice, ElectronicDocumentType::CreditNote, '04', [['description' => 'Descuento por volumen', 'quantity' => '1', 'unit_price' => '15']]);

        $fresh = $sale->fresh();
        $this->assertSame('35.00', $fresh?->balance);
        $this->assertSame('no_aplica', $note->refund_status);
        $this->assertSame('35.00', $this->inContext(fn () => $fresh->installments()->firstOrFail()->amount));
        // Descuento global: no reingresa stock (preferencia por defecto).
        $this->assertSame(0, $this->inContext(fn () => StockMovement::query()->where('type', MovementType::SaleReturn)->count()));
    }

    public function test_debit_note_adds_receivable(): void
    {
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['debit_note_due_days' => 15]));
        $sale = $this->acceptedSale('1');
        $invoice = $this->documentOf($sale);

        $note = $this->note($invoice, ElectronicDocumentType::DebitNote, '01', [['description' => 'Intereses por mora', 'quantity' => '1', 'unit_price' => '23.60']]);

        $this->assertSame('FD01', $note->series);
        $this->assertSame('23.60', $note->total);
        $fresh = $sale->fresh();
        $this->assertSame('23.60', $fresh?->balance);
        $this->assertSame(PaymentStatus::Partial, $fresh?->payment_status);
        $installment = $this->inContext(fn () => $fresh->installments()->firstOrFail());
        $this->assertSame(now()->addDays(15)->toDateString(), $installment->due_date->toDateString());

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/notas-debito')
            && $r->data()['items'][0]['unidad'] === 'ZZ'
            && $r->data()['items'][0]['precio_unitario'] === 23.6
            && ! isset($r->data()['forma_pago']));
    }

    public function test_effects_wait_for_acceptance(): void
    {
        $sale = $this->acceptedSale('2');
        $invoice = $this->documentOf($sale);

        // Nota creada pero aún no emitida (por emitir): no debe tener efectos.
        $note = $this->inContext(fn () => app(NoteService::class)->create($this->admin, $invoice, ElectronicDocumentType::CreditNote, '06', null, [], 'efectivo'));

        $this->assertNull($note->effects_applied_at);
        $this->assertSame(SaleStatus::Completed, $sale->fresh()?->status);

        $this->inContext(fn () => app(NoteService::class)->applyEffects($note));
        $this->assertNull($note->fresh()?->effects_applied_at, 'Sin aceptar no se aplican efectos.');
    }

    public function test_rules_series_preferences_and_permissions(): void
    {
        // Documento no aceptado.
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => false]));
        $pending = $this->documentOf($this->acceptedSale('1'));
        try {
            $this->note($pending, ElectronicDocumentType::CreditNote, '01');
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('document', $e->errors());
        }
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true]));

        // Boleta sin serie BD01 para nota de débito.
        $boleta = $this->documentOf($this->acceptedSale('1', ['document_kind' => DocumentKind::Receipt, 'customer_id' => $this->dniCustomer->id]));
        try {
            $this->note($boleta, ElectronicDocumentType::DebitNote, '01', [['description' => 'Interés', 'quantity' => '1', 'unit_price' => '5']]);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertStringContainsString('«B»', $e->getMessage());
        }

        // Motivo deshabilitado por preferencia.
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['credit_note_reasons' => ['01', '07']]));
        $invoice = $this->documentOf($this->acceptedSale('1'));
        try {
            $this->note($invoice, ElectronicDocumentType::CreditNote, '04', [['description' => 'x', 'quantity' => '1', 'unit_price' => '1']]);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason_code', $e->errors());
        }

        // Pantalla y permisos.
        $this->actingAs($this->admin)->get("/comprobantes/{$invoice->id}/notas/credito")
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('billing/note-create')->has('reasons', 2)->where('affected.id', $invoice->id));

        $this->actingAs($this->admin)->post("/comprobantes/{$invoice->id}/notas/credito", [
            'reason_code' => '07', 'refund_mode' => 'ninguno',
            'lines' => [['source_item_id' => $invoice->items[0]->id, 'quantity' => '1', 'unit_price' => '10']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->actingAs($cashier)->get("/comprobantes/{$invoice->id}/notas/credito")->assertForbidden();
        $this->actingAs($cashier)->post("/comprobantes/{$invoice->id}/notas/debito", ['reason_code' => '01'])->assertForbidden();
        $this->actingAs($this->admin)->get("/comprobantes/{$invoice->id}/notas/otra")->assertNotFound();
    }
}
