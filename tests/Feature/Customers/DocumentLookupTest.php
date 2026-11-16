<?php

namespace Tests\Feature\Customers;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Security\SystemRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesSunatApi;
use Tests\TestCase;

class DocumentLookupTest extends TestCase
{
    use FakesSunatApi;
    use RefreshDatabase;

    private User $seller;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = $this->companyUser(SystemRole::Seller);
        $this->company = Company::query()->findOrFail($this->seller->default_company_id);
        $this->connectIntegration($this->company);
    }

    public function test_ruc_lookup_returns_data_and_warns_about_inactive_taxpayers()
    {
        Http::fake([$this->apiBase.'/buscar-documento*' => Http::response($this->ok([
            'razon_social' => 'Empresa Baja S.A.C.',
            'direccion' => 'JR. ANTIGUO 1',
            'estado' => 'BAJA DE OFICIO',
            'condicion' => 'NO HABIDO',
        ]))]);

        $this->actingAs($this->seller)
            ->postJson(route('customers.lookup'), ['document_type' => '6', 'document_number' => '20131312955'])
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('data.name', 'EMPRESA BAJA S.A.C.')
            ->assertJsonPath('data.address', 'JR. ANTIGUO 1')
            ->assertJsonCount(3, 'warnings')
            ->assertJsonPath('existing', null);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'buscar-documento?tipo=6&numero=20131312955'));
        $this->assertDatabaseHas('customer_lookups', ['document_number' => '20131312955', 'result' => 'encontrado']);
        // La consulta no guarda al cliente: lo confirma el usuario.
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_dni_lookup_builds_the_full_name()
    {
        Http::fake([$this->apiBase.'/buscar-documento*' => Http::response($this->ok([
            'nombres' => 'Ana María', 'apellido_paterno' => 'Quispe', 'apellido_materno' => 'Rojas',
        ]))]);

        $this->actingAs($this->seller)
            ->postJson(route('customers.lookup'), ['document_type' => '1', 'document_number' => '45678912'])
            ->assertJsonPath('data.name', 'ANA MARÍA QUISPE ROJAS')
            ->assertJsonCount(0, 'warnings');
    }

    public function test_not_found_is_reported_and_existing_customers_are_flagged()
    {
        app(CompanyContext::class)->run($this->company, fn () => Customer::create([
            'document_type' => IdentityDocumentType::Dni, 'document_number' => '45678912', 'name' => 'YA EXISTE',
        ]));
        Http::fake([$this->apiBase.'/buscar-documento*' => Http::response(['estado' => 'error', 'mensaje' => 'No encontrado'], 404)]);

        $this->actingAs($this->seller)
            ->postJson(route('customers.lookup'), ['document_type' => '1', 'document_number' => '45678912'])
            ->assertOk()
            ->assertJsonPath('found', false)
            ->assertJsonPath('existing.name', 'YA EXISTE');

        $this->assertDatabaseHas('customer_lookups', ['result' => 'no_encontrado']);
    }

    public function test_invalid_numbers_are_rejected_without_calling_the_api()
    {
        $this->actingAs($this->seller)
            ->postJson(route('customers.lookup'), ['document_type' => '6', 'document_number' => '20131312954'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document_number');

        Http::assertNothingSent();
    }

    public function test_lookup_without_integration_explains_what_to_do()
    {
        $user = $this->companyUser(SystemRole::Seller);

        $this->actingAs($user)
            ->postJson(route('customers.lookup'), ['document_type' => '1', 'document_number' => '45678912'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document_number');
    }
}
