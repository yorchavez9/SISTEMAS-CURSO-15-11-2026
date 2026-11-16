<?php

namespace Tests\Feature\Billing;

use App\Console\Commands\TrackElectronicDocuments;
use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Services\GuideService;
use App\Domain\Company\Enums\SeriesType;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Inventory\Services\TransferService;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Models\Sale;
use App\Domain\Security\SystemRole;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

class GuidesTest extends SalesTestCase
{
    use FakesSunatApi;

    private int $next = 0;

    /** La API simulada devuelve siempre el mismo número (caso de error). */
    private bool $duplicate = false;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->connectIntegration($this->company);
        $this->inContext(function () {
            $this->company->forceFill(['ruc' => '20131312955', 'business_name' => 'EMPRESA DEMO SAC'])->save();
            Establishment::query()->where('cod_local', '0000')->update(['ubigeo' => '150101', 'address' => 'AV LIMA 123']);
            Establishment::query()->where('cod_local', '0001')->update(['ubigeo' => '150203', 'address' => 'AV ITALIA 456']);
            DocumentSeries::create(['establishment_id' => $this->main->establishment_id, 'document_type' => SeriesType::DispatchGuide, 'series' => 'T001', 'is_default' => true, 'is_active' => true]);
            DocumentSeries::create(['establishment_id' => $this->secondary->establishment_id, 'document_type' => SeriesType::DispatchGuide, 'series' => 'T002', 'is_default' => true, 'is_active' => true]);
            app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true, 'billing_realtime_wait_seconds' => 0]);
        });

        Http::fake([
            "{$this->apiBase}/guias-remision" => function () {
                $this->next = $this->duplicate ? 5 : $this->next + 1;

                return Http::response($this->ok(['id' => 59 + $this->next, 'serie' => 'T001', 'correlativo' => $this->next, 'sunat_status' => 'enviado']), 201);
            },
            "{$this->apiBase}/guias-remision/60/estado" => Http::response($this->ok(['id' => 60, 'serie' => 'T001', 'correlativo' => 1, 'sunat_status' => 'aceptado', 'sunat_codigo' => '0'])),
            "{$this->apiBase}/*" => Http::response('x', 200, ['Content-Type' => 'application/octet-stream']),
        ]);
    }

    private function noteSale(): Sale
    {
        $product = $this->product('G-1');
        $service = $this->product('SRV', tracksStock: false);
        $this->withStock($product, '10');
        $this->openSession();

        return $this->confirm($this->saleData($product, '3', [
            'document_kind' => DocumentKind::SaleNote,
            'customer_id' => $this->rucCustomer->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => '3', 'unit_price' => null, 'discount' => null],
                ['product_id' => $service->id, 'quantity' => '1', 'unit_price' => null, 'discount' => null],
            ],
            'payments' => $this->cashPayment('40.00'),
        ]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $prefill, array $overrides = []): array
    {
        return array_replace_recursive($prefill, [
            'total_weight' => '12.5',
            'packages' => '2',
            'end' => ['ubigeo' => $prefill['end']['ubigeo'] ?: '150203', 'address' => $prefill['end']['address'] ?: 'JR COMERCIO 9'],
            'vehicle' => ['plate' => 'ABC123', 'secondary' => ['XYZ789']],
            'drivers' => [['doc_type' => '1', 'doc_number' => '44004400', 'first_name' => 'Roberto', 'last_name' => 'Rodriguez', 'license' => 'Q44004400']],
        ], $overrides);
    }

    private function create(array $input, mixed $source = null): ElectronicDocument
    {
        return $this->inContext(fn () => app(GuideService::class)->create($this->admin, $input, $source));
    }

    public function test_guide_from_sale_private_transport_is_issued_and_tracked_by_ticket(): void
    {
        $sale = $this->noteSale();
        $prefill = $this->inContext(fn () => app(GuideService::class)->prefill($sale, null));

        $this->assertSame('01', $prefill['transfer_reason']);
        $this->assertCount(1, $prefill['items'], 'Los servicios no se trasladan.');
        $this->assertSame('20100070970', $prefill['recipient']['doc_number']);
        $this->assertSame('150101', $prefill['start']['ubigeo']);

        $guide = $this->create($this->input($prefill), $sale);

        Http::assertSent(function (Request $r): bool {
            $b = $r->data();

            return str_ends_with($r->url(), '/guias-remision')
                && $b['serie'] === 'T001'
                && $b['destinatario'] === ['tipo_doc' => '6', 'num_doc' => '20100070970', 'razon_social' => 'CLIENTE SAC']
                && $b['cod_traslado'] === '01' && $b['mod_traslado'] === '02'
                && $b['peso_total'] === 12.5 && $b['und_peso_total'] === 'KGM' && $b['num_bultos'] === 2
                && $b['vehiculo'] === ['placa' => 'ABC123', 'secundarios' => [['placa' => 'XYZ789']]]
                && $b['conductor'] === ['tipo' => 'Principal', 'tipo_doc' => '1', 'num_doc' => '44004400', 'nombres' => 'ROBERTO', 'apellidos' => 'RODRIGUEZ', 'licencia' => 'Q44004400']
                && ! isset($b['conductores']) && ! isset($b['transportista']) && ! isset($b['fecha_de_entrega_al_transportista'])
                && $b['items'] === [['codigo' => 'G-1', 'descripcion' => 'Producto G-1', 'cantidad' => 3, 'unidad' => 'NIU']];
        });

        $this->assertSame(ElectronicDocumentType::DispatchGuide, $guide->document_type);
        $this->assertSame(ElectronicStatus::Registered, $guide->fresh()?->status);

        $this->travel(2)->hours();
        $this->artisan(TrackElectronicDocuments::class)->assertSuccessful();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/guias-remision/60/estado'));
        $this->assertSame(ElectronicStatus::Accepted, $guide->fresh()?->status);

        // El comprobante de la venta no es la guía.
        $this->assertNull($this->inContext(fn () => $sale->electronicDocument()->first()));

        $this->actingAs($this->admin)->get("/comprobantes/{$guide->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('document.guide.source.label', $sale->code())
                ->where('document.guide.drivers.0.licencia', 'Q44004400')
                ->where('can.correct', false)
                ->where('voidPlan.route', 'no_disponible'));
    }

    public function test_public_transport_requires_carrier_and_sends_it(): void
    {
        $prefill = $this->inContext(fn () => app(GuideService::class)->prefill($this->noteSale(), null));

        try {
            $this->create($this->input($prefill, ['transport_mode' => '01']));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('carrier.ruc', $e->errors());
        }

        $this->create($this->input($prefill, ['transport_mode' => '01', 'carrier' => ['ruc' => '20100070970', 'name' => 'Transportes SAC', 'mtc' => '0001']]));

        Http::assertSent(fn (Request $r) => ($r->data()['transportista'] ?? null) === ['tipo_doc' => '6', 'num_doc' => '20100070970', 'razon_social' => 'TRANSPORTES SAC', 'nro_mtc' => '0001']
            && isset($r->data()['fecha_de_entrega_al_transportista'])
            && ! isset($r->data()['vehiculo']) && ! isset($r->data()['conductor']));
    }

    public function test_multiple_drivers_and_small_vehicle(): void
    {
        $prefill = $this->inContext(fn () => app(GuideService::class)->prefill($this->noteSale(), null));

        $this->create($this->input($prefill, ['drivers' => [1 => ['doc_type' => '1', 'doc_number' => '55005500', 'first_name' => 'Pedro', 'last_name' => 'Lopez', 'license' => 'Q55005500']]]));
        Http::assertSent(fn (Request $r) => count($r->data()['conductores'] ?? []) === 2 && ($r->data()['conductores'][1]['tipo'] ?? null) === 'Secundario');

        $m1l = $this->input($prefill, ['vehicle_m1l' => true]);
        unset($m1l['vehicle'], $m1l['drivers']);
        $this->create($m1l);
        Http::assertSent(fn (Request $r) => ($r->data()['indicadores'] ?? null) === [GuideService::M1L] && ! isset($r->data()['vehiculo']));
    }

    public function test_transfer_between_establishments_requires_ruc_and_locals(): void
    {
        $product = $this->product('T-1');
        $this->withStock($product, '10');
        $transfer = $this->inContext(fn () => app(TransferService::class)->create($this->admin, $this->main, $this->secondary, null, [
            ['product_id' => $product->id, 'quantity' => '4'],
        ], sendNow: false));

        $prefill = $this->inContext(fn () => app(GuideService::class)->prefill(null, $transfer));
        $this->assertSame('04', $prefill['transfer_reason']);
        $this->assertSame(['0000', '0001'], [$prefill['start']['cod_local'], $prefill['end']['cod_local']]);

        try {
            $this->create($this->input($prefill, ['end' => ['cod_local' => '0000']]), $transfer);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('end.cod_local', $e->errors());
        }

        $this->create($this->input($prefill), $transfer);
        Http::assertSent(fn (Request $r) => ($r->data()['cod_traslado'] ?? null) === '04'
            && $r->data()['partida_ruc'] === '20131312955' && $r->data()['llegada_cod_local'] === '0001'
            && $r->data()['items'][0]['cantidad'] === 4);
    }

    public function test_preferences_series_and_permissions(): void
    {
        $sale = $this->noteSale();
        $prefill = $this->inContext(fn () => app(GuideService::class)->prefill($sale, null));

        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['guide_transfer_reasons' => ['04']]));
        try {
            $this->create($this->input($prefill));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('transfer_reason', $e->errors());
        }
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['guide_transfer_reasons' => ['01', '04']]));

        $this->inContext(fn () => DocumentSeries::query()->where('series', 'T001')->update(['is_active' => false]));
        try {
            $this->create($this->input($prefill));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('establishment_id', $e->errors());
        }
        $this->inContext(fn () => DocumentSeries::query()->where('series', 'T001')->update(['is_active' => true]));

        $this->actingAs($this->admin)->get("/comprobantes/guias/crear?venta={$sale->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('billing/guide-create')->where('initial.source.label', $sale->code())->has('reasons', 2));
        $this->actingAs($this->admin)->post('/comprobantes/guias', $this->input($prefill))->assertRedirect()->assertSessionHasNoErrors();

        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);
        $this->actingAs($cashier)->get('/comprobantes/guias/crear')->assertForbidden();
        $this->actingAs($cashier)->post('/comprobantes/guias', $this->input($prefill))->assertForbidden();
    }

    public function test_duplicate_number_from_api_goes_to_review(): void
    {
        $this->duplicate = true;
        $prefill = $this->inContext(fn () => app(GuideService::class)->prefill($this->noteSale(), null));

        $this->create($this->input($prefill));
        // Mismo número e id devueltos para otro comprobante.
        $second = $this->create($this->input($prefill));

        $this->assertSame(ElectronicStatus::NeedsReview, $second->fresh()?->status);
        $this->assertStringContainsString('ya registrado', (string) $second->fresh()?->last_error);
    }
}
