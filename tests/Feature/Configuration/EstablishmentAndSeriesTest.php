<?php

namespace Tests\Feature\Configuration;

use App\Domain\Company\Enums\SeriesType;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Support\CompanyContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesSunatApi;
use Tests\TestCase;

class EstablishmentAndSeriesTest extends TestCase
{
    use FakesSunatApi;
    use RefreshDatabase;

    private User $admin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->companyUser();
        $this->company = Company::query()->findOrFail($this->admin->default_company_id);
        $this->connectIntegration($this->company);
    }

    private function inContext(callable $callback): mixed
    {
        return app(CompanyContext::class)->run($this->company, $callback);
    }

    public function test_branch_is_created_in_the_api_with_the_collection_field_names()
    {
        Http::fake([$this->apiBase.'/sucursales' => Http::response($this->ok(['id' => 33, 'cod_local' => '0002']), 201)]);

        $this->actingAs($this->admin)
            ->post(route('configuration.establishments.store'), [
                'cod_local' => '0002',
                'name' => 'Sucursal Sur',
                'address' => 'Av. Sur 200',
                'ubigeo' => '150101',
                'is_main' => false,
            ])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request['cod_local'] === '0002'
            && $request['nombre'] === 'Sucursal Sur'
            && $request['direccion'] === 'AV. SUR 200'
            && $request['es_principal'] === false);

        $this->assertSame(33, $this->inContext(fn () => Establishment::query()->where('cod_local', '0002')->value('api_id')));
    }

    public function test_api_errors_are_shown_and_nothing_is_saved()
    {
        Http::fake([$this->apiBase.'/sucursales' => Http::response(['estado' => 'error', 'mensaje' => 'El cod_local ya existe.', 'errores' => ['cod_local' => ['Duplicado']]], 422)]);

        $this->actingAs($this->admin)
            ->post(route('configuration.establishments.store'), [
                'cod_local' => '0002', 'name' => 'X', 'address' => 'Y', 'ubigeo' => '150101',
            ])
            ->assertSessionHasErrors('api');

        $this->assertDatabaseCount('establishments', 0);
    }

    public function test_series_are_created_in_batch_and_validated_by_prefix()
    {
        $establishment = $this->inContext(fn () => Establishment::create(['api_id' => 10, 'cod_local' => '0000', 'name' => 'Principal', 'address' => 'X']));

        $this->actingAs($this->admin)
            ->post(route('configuration.series.store'), [
                'establishment_id' => $establishment->id,
                'items' => [['document_type' => 'factura', 'series' => 'B001']],
            ])
            ->assertSessionHasErrors('items.0.series');

        Http::fake([
            $this->apiBase.'/series' => Http::sequence()
                ->push($this->ok([]), 201)
                ->push($this->ok([
                    ['id' => 91, 'tipo' => 'factura', 'serie' => 'F001', 'sucursal_id' => 10, 'correlativo' => 0],
                    ['id' => 92, 'tipo' => 'boleta', 'serie' => 'B001', 'sucursal_id' => 10, 'correlativo' => 0],
                ])),
            $this->apiBase.'/series?*' => Http::response($this->ok([
                ['id' => 91, 'tipo' => 'factura', 'serie' => 'F001', 'sucursal_id' => 10, 'correlativo' => 0],
                ['id' => 92, 'tipo' => 'boleta', 'serie' => 'B001', 'sucursal_id' => 10, 'correlativo' => 0],
            ])),
        ]);

        $this->actingAs($this->admin)
            ->post(route('configuration.series.store'), [
                'establishment_id' => $establishment->id,
                'items' => [
                    ['document_type' => 'factura', 'series' => 'f001'],
                    ['document_type' => 'boleta', 'series' => 'B001'],
                ],
            ])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request['series'][0] === ['tipo' => 'factura', 'serie' => 'F001', 'sucursal_id' => 10, 'correlativo_inicial' => 0]);

        $this->inContext(function () {
            $this->assertSame([91, 92], DocumentSeries::query()->orderBy('api_id')->pluck('api_id')->all());
            $this->assertSame(2, DocumentSeries::query()->where('is_default', true)->count());
        });
    }

    public function test_used_series_cannot_be_deleted()
    {
        $series = $this->inContext(function () {
            $establishment = Establishment::create(['api_id' => 10, 'cod_local' => '0000', 'name' => 'Principal', 'address' => 'X']);

            return DocumentSeries::create(['establishment_id' => $establishment->id, 'api_id' => 20, 'document_type' => SeriesType::Invoice, 'series' => 'F001', 'last_number' => 5]);
        });

        $this->actingAs($this->admin)
            ->delete(route('configuration.series.destroy', $series->id))
            ->assertSessionHasErrors('series');

        Http::assertNothingSent();
        $this->assertNotNull($this->inContext(fn () => DocumentSeries::query()->find($series->id)));
    }

    public function test_establishments_of_another_company_are_not_reachable()
    {
        $other = $this->companyUser();
        $otherCompany = Company::query()->findOrFail($other->default_company_id);
        $foreign = app(CompanyContext::class)->run($otherCompany, fn () => Establishment::create(['cod_local' => '0000', 'name' => 'Ajena', 'address' => 'X']));

        $this->actingAs($this->admin)
            ->post(route('configuration.establishments.default', $foreign->id))
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->delete(route('configuration.establishments.destroy', $foreign->id))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_readiness_checklist_reflects_the_configuration()
    {
        $this->actingAs($this->admin)
            ->get(route('configuration.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('configuration/index')
                ->where('steps.0.done', true)
                ->where('steps.3.done', false));
    }
}
