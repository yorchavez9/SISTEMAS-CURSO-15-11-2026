<?php

namespace Tests\Feature\Configuration;

use App\Domain\Company\Enums\IntegrationStatus;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Models\Company;
use App\Domain\Security\SystemRole;
use App\Integrations\SunatApi\AllowedBaseUrls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakesSunatApi;
use Tests\TestCase;

class IntegrationTest extends TestCase
{
    use FakesSunatApi;
    use RefreshDatabase;

    private function admin(): array
    {
        $user = $this->companyUser();

        return [$user, Company::query()->findOrFail($user->default_company_id)];
    }

    public function test_valid_credentials_are_validated_before_being_stored_encrypted()
    {
        [$admin, $company] = $this->admin();
        Http::fake([
            $this->apiBase.'/empresa' => Http::response($this->ok($this->apiCompany($company->ruc))),
            $this->apiBase.'/sucursales*' => Http::response($this->ok([])),
            $this->apiBase.'/series*' => Http::response($this->ok([])),
        ]);

        $this->actingAs($admin)
            ->put(route('configuration.integration.update'), [
                'base_url' => $this->apiBase,
                'api_key' => 'mi-api-key-9876',
                'api_secret' => 'super-secreto',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('configuration.integration.edit'));

        Http::assertSent(fn (Request $request) => $request->url() === $this->apiBase.'/empresa'
            && $request->hasHeader('X-Api-Key', 'mi-api-key-9876')
            && $request->hasHeader('X-Api-Secret', 'super-secreto'));

        $raw = DB::table('api_integrations')->where('company_id', $company->id)->first();
        $this->assertNotNull($raw);
        $this->assertStringNotContainsString('super-secreto', (string) $raw->api_secret);
        $this->assertStringNotContainsString('mi-api-key', (string) $raw->api_key);
        $this->assertSame('9876', $raw->api_key_last4);
        $this->assertSame(IntegrationStatus::Connected->value, $raw->status);
    }

    public function test_invalid_credentials_are_not_stored()
    {
        [$admin] = $this->admin();
        $this->fakeInvalidCredentials();

        $this->actingAs($admin)
            ->put(route('configuration.integration.update'), [
                'base_url' => $this->apiBase,
                'api_key' => 'mala',
                'api_secret' => 'mala',
            ])
            ->assertSessionHasErrors('api_key');

        $this->assertDatabaseCount('api_integrations', 0);
        $this->assertDatabaseHas('api_connection_logs', ['result' => 'credenciales_invalidas']);
    }

    public function test_credentials_bring_all_the_company_data_even_with_another_ruc()
    {
        [$admin, $company] = $this->admin();
        Http::fake([
            $this->apiBase.'/empresa' => Http::response($this->ok($this->apiCompany('20100070970', [
                'razon_social' => 'EMPRESA DE LA CUENTA SAC', 'tax_regime' => 'mype', 'tasa_igv_vigente' => 18, 'entorno' => 'production',
            ]))),
            $this->apiBase.'/sucursales*' => Http::response($this->ok([
                ['id' => 10, 'cod_local' => '0000', 'nombre' => 'Principal API', 'direccion' => 'AV. API 1', 'ubigeo' => '150101', 'es_principal' => true],
                ['id' => 11, 'cod_local' => '0002', 'nombre' => 'Sur', 'direccion' => 'AV. SUR 2', 'ubigeo' => '150101', 'es_principal' => false],
            ])),
            $this->apiBase.'/series*' => Http::response($this->ok([
                ['id' => 20, 'tipo' => 'factura', 'serie' => 'F007', 'sucursal_id' => 10, 'correlativo' => 40],
                ['id' => 21, 'tipo' => 'boleta', 'serie' => 'B007', 'sucursal_id' => 11, 'correlativo' => 5],
            ])),
        ]);

        $this->actingAs($admin)
            ->put(route('configuration.integration.update'), [
                'base_url' => $this->apiBase, 'api_key' => 'otra-key', 'api_secret' => 'otro',
            ])
            ->assertSessionHasNoErrors();

        // Sin revisión previa: todo queda aplicado con los datos de la API.
        $company = $company->fresh();
        $this->assertSame('20100070970', $company?->ruc);
        $this->assertSame('EMPRESA DE LA CUENTA SAC', $company?->business_name);
        $this->assertSame('mype', $company?->settingsOrDefault()->tax_regime);
        $this->assertSame('production', $company?->settingsOrDefault()->sunat_environment);
        $this->assertDatabaseHas('establishments', ['company_id' => $company?->id, 'cod_local' => '0002', 'name' => 'Sur', 'api_id' => 11]);
        $this->assertDatabaseHas('document_series', ['company_id' => $company?->id, 'series' => 'F007', 'last_number' => 40]);
        $this->assertDatabaseHas('document_series', ['company_id' => $company?->id, 'series' => 'B007', 'last_number' => 5]);
        $this->assertDatabaseHas('api_sync_logs', ['company_id' => $company?->id, 'scope' => 'todo', 'status' => 'aplicado']);
        $this->assertDatabaseCount('api_integrations', 1);
    }

    public function test_credentials_of_a_ruc_registered_as_another_company_are_rejected()
    {
        [$admin] = $this->admin();
        Company::factory()->create(['ruc' => '20100070970']);
        Http::fake([$this->apiBase.'/empresa' => Http::response($this->ok($this->apiCompany('20100070970')))]);

        $this->actingAs($admin)
            ->put(route('configuration.integration.update'), [
                'base_url' => $this->apiBase, 'api_key' => 'otra-key', 'api_secret' => 'otro',
            ])
            ->assertSessionHasErrors('api_key');

        $this->assertDatabaseCount('api_integrations', 0);
    }

    public function test_base_url_is_free_but_never_internal()
    {
        [$admin] = $this->admin();

        // Cualquier HTTPS público es válido (cada cuenta puede tener su URL).
        $this->assertNull(AllowedBaseUrls::problem('https://otra-api.example.com/api/v2'));
        $this->assertNull(AllowedBaseUrls::problem('https://api.proveedor.pe:8443/v1'));

        // Lo que apunta a la red interna o expone datos, nunca.
        AllowedBaseUrls::resolveUsing(fn (string $host): array => $host === 'interno.example.com' ? ['10.0.0.5'] : ['93.184.216.34']);
        foreach ([
            'http://otra-api.example.com/api/v1',      // sin HTTPS
            'https://127.0.0.1/api',                   // loopback
            'https://169.254.169.254/latest',          // metadatos de la nube
            'https://192.168.1.10/api',                // red privada
            'https://[::1]/api',                       // loopback IPv6
            'https://localhost/api',
            'https://interno.example.com/api',         // DNS que resuelve a IP privada
            'https://user:pass@otra-api.example.com',  // credenciales en la URL
            'https://otra-api.example.com/api?x=1',    // parámetros
            'no-es-una-url',
        ] as $url) {
            $this->assertNotNull(AllowedBaseUrls::problem($url), $url);
        }

        AllowedBaseUrls::resolveUsing(fn (string $host): array => []);
        $this->assertStringContainsString('No se encontró', (string) AllowedBaseUrls::problem('https://no-existe.example.com/api'));

        // El formulario muestra el motivo y no llama a la API.
        $this->actingAs($admin)
            ->put(route('configuration.integration.update'), [
                'base_url' => 'https://127.0.0.1/api/v1', 'api_key' => 'abcd', 'api_secret' => 'abcd',
            ])
            ->assertSessionHasErrors(['base_url' => 'La URL no puede apuntar a la red interna.']);
        Http::assertNothingSent();

        // Endurecimiento opcional por .env: solo los hosts listados.
        AllowedBaseUrls::resolveUsing(fn (string $host): array => ['93.184.216.34']);
        config(['sunat_api.allowed_hosts' => ['sunat.kodevo.es']]);
        $this->assertNotNull(AllowedBaseUrls::problem('https://otra-api.example.com/api/v1'));
        $this->assertNull(AllowedBaseUrls::problem('https://sunat.kodevo.es/api/v1'));
    }

    public function test_blank_secret_keeps_the_current_one()
    {
        [$admin, $company] = $this->admin();
        $this->connectIntegration($company, 'old-key-1111', 'secreto-vigente');
        Http::fake([$this->apiBase.'/empresa' => Http::response($this->ok($this->apiCompany($company->ruc)))]);

        $this->actingAs($admin)
            ->put(route('configuration.integration.update'), [
                'base_url' => $this->apiBase, 'api_key' => 'new-key-2222', 'api_secret' => '',
            ])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request) => $request->hasHeader('X-Api-Secret', 'secreto-vigente'));

        $integration = ApiIntegration::withoutGlobalScope('company')->where('company_id', $company->id)->firstOrFail();
        $this->assertSame('new-key-2222', $integration->api_key);
        $this->assertSame('secreto-vigente', $integration->api_secret);
        $this->assertSame(2, $integration->credential_version);
    }

    public function test_integration_page_never_exposes_the_credentials()
    {
        [$admin, $company] = $this->admin();
        $this->connectIntegration($company, 'visible-key-5555', 'nunca-visible');

        $response = $this->actingAs($admin)->get(route('configuration.integration.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('configuration/integration')
                ->where('integration.api_key_last4', '5555')
                ->where('integration.has_secret', true));

        $json = json_encode($response->viewData('page'), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('nunca-visible', $json);
        $this->assertStringNotContainsString('visible-key-5555', $json);
    }

    public function test_regenerate_stores_the_new_pair()
    {
        [$admin, $company] = $this->admin();
        $this->connectIntegration($company);

        Http::fake([
            $this->apiBase.'/empresa/credenciales/regenerar' => Http::response($this->ok(['api_key' => 'nueva-key-7777', 'api_secret' => 'nuevo-secreto'])),
            'sunat.kodevo.es/api/health' => Http::response(['estado' => 'ok']),
            $this->apiBase.'/empresa' => Http::response($this->ok($this->apiCompany($company->ruc))),
            $this->apiBase.'/sunat/estado' => Http::response($this->ok(['disponible' => true, 'circuit' => 'closed'])),
        ]);

        $this->actingAs($admin)
            ->post(route('configuration.integration.regenerate'))
            ->assertSessionHasNoErrors();

        $integration = ApiIntegration::withoutGlobalScope('company')->where('company_id', $company->id)->firstOrFail();
        $this->assertSame('nueva-key-7777', $integration->api_key);
        $this->assertSame('nuevo-secreto', $integration->api_secret);
        $this->assertNull($integration->locked_until);
        $this->assertSame(2, $integration->credential_version);
    }

    public function test_connection_test_reports_each_level()
    {
        [$admin, $company] = $this->admin();
        $this->connectIntegration($company);

        Http::fake([
            'sunat.kodevo.es/api/health' => Http::response(['estado' => 'ok']),
            $this->apiBase.'/empresa' => Http::response(['estado' => 'error', 'mensaje' => 'Credenciales de API inválidas.'], 401),
        ]);

        $this->actingAs($admin)
            ->post(route('configuration.integration.test'))
            ->assertSessionHas('integration_test', fn (array $result) => $result['api'] === true && $result['credentials'] === false);

        $this->assertSame(
            IntegrationStatus::InvalidCredentials,
            ApiIntegration::withoutGlobalScope('company')->where('company_id', $company->id)->firstOrFail()->status,
        );
    }

    public function test_only_authorized_roles_manage_the_integration()
    {
        $supervisor = $this->companyUser(SystemRole::Supervisor);

        $this->actingAs($supervisor)->get(route('configuration.integration.edit'))->assertOk();
        $this->actingAs($supervisor)
            ->put(route('configuration.integration.update'), ['base_url' => $this->apiBase, 'api_key' => 'abcd', 'api_secret' => 'abcd'])
            ->assertForbidden();
        $this->actingAs($supervisor)->post(route('configuration.integration.regenerate'))->assertForbidden();

        $this->actingAs($this->companyUser(SystemRole::Seller))
            ->get(route('configuration.integration.edit'))
            ->assertForbidden();
    }
}
