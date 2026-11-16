<?php

namespace Tests\Feature\Configuration;

use App\Domain\Company\Models\Company;
use App\Domain\Security\SystemRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakesSunatApi;
use Tests\TestCase;

class CompanyProfileTest extends TestCase
{
    use FakesSunatApi;
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    private bool $regimeFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->companyUser();
        $this->company = Company::query()->findOrFail($this->admin->default_company_id);
        $this->company->forceFill(['ruc' => '20131312955'])->save();
        $this->connectIntegration($this->company);

        Http::fake(["{$this->apiBase}/empresa" => function (Request $r) {
            $body = $r->data();
            if ($this->regimeFails && isset($body['tax_regime'])) {
                return Http::response(['estado' => 'error', 'mensaje' => 'Régimen no permitido'], 422);
            }
            $rate = isset($body['igv_rate_override']) ? $body['igv_rate_override'] : (($body['tax_regime'] ?? 'general') === 'rus' ? 0 : 18);

            return Http::response($this->ok($this->apiCompany('20131312955', [
                'razon_social' => $body['razon_social'] ?? 'X',
                'tax_regime' => $body['tax_regime'] ?? 'general',
                'tasa_igv_vigente' => $rate,
                'entorno' => $body['entorno'] ?? 'beta',
            ])));
        }]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function data(array $overrides = []): array
    {
        return $overrides + [
            'business_name' => 'nueva razón social sac',
            'trade_name' => 'Nueva',
            'fiscal_address' => 'av. siempre viva 742',
            'ubigeo' => '150101',
            'department' => 'lima',
            'province' => 'lima',
            'district' => 'miraflores',
            'phones' => '+51 999 111 222, 01 555 4444',
            'emails' => 'ventas@nueva.pe',
            'thanks_message' => 'Gracias por preferirnos',
            'sunat_environment' => 'beta',
            'tax_regime' => 'general',
            'nrus_category' => '',
            'igv_rate_override' => '',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function puts(): array
    {
        return array_values(array_map(fn ($pair) => $pair[0]->data(), Http::recorded(fn (Request $r) => $r->method() === 'PUT')->all()));
    }

    public function test_all_company_data_can_be_updated_and_regime_goes_in_its_own_request(): void
    {
        $this->actingAs($this->admin)->put('/configuracion/empresa', $this->data(['tax_regime' => 'mype', 'igv_rate_override' => '10.5']))
            ->assertSessionHasNoErrors();

        [$datos, $regimen, $tasa] = $this->puts();
        $this->assertSame('20131312955', $datos['ruc']);
        $this->assertSame('NUEVA RAZÓN SOCIAL SAC', $datos['razon_social']);
        $this->assertSame('Gracias por preferirnos', $datos['mensaje_agradecimiento']);
        $this->assertSame('beta', $datos['entorno']);
        $this->assertSame(['+51 999 111 222', '01 555 4444'], $datos['telefonos']);
        $this->assertArrayNotHasKey('tax_regime', $datos, 'El régimen no va con los datos (colección 02).');
        $this->assertArrayNotHasKey('client_secret', $datos);
        $this->assertSame(['tax_regime' => 'mype'], $regimen);
        $this->assertSame(['igv_rate_override' => 10.5], $tasa);

        $company = $this->company->fresh();
        $this->assertSame('NUEVA RAZÓN SOCIAL SAC', $company?->business_name);
        $this->assertSame('MIRAFLORES', $company?->district);
        $this->assertSame('Gracias por preferirnos', $company?->thanks_message);
        $settings = $company?->settingsOrDefault();
        $this->assertSame('mype', $settings?->tax_regime);
        $this->assertSame('10.5000', (string) $settings?->igv_rate_override);
        $this->assertEquals(10.5, (float) $settings?->igv_rate);

        $this->actingAs($this->admin)->get('/configuracion/empresa')
            ->assertInertia(fn (Assert $p) => $p->where('profile.business_name', 'NUEVA RAZÓN SOCIAL SAC')
                ->where('profile.thanks_message', 'Gracias por preferirnos')->etc());
    }

    public function test_unchanged_regime_and_rate_send_a_single_request(): void
    {
        $this->actingAs($this->admin)->put('/configuracion/empresa', $this->data())->assertSessionHasNoErrors();

        $this->assertCount(1, $this->puts());
    }

    public function test_production_requires_explicit_confirmation(): void
    {
        $this->actingAs($this->admin)->put('/configuracion/empresa', $this->data(['sunat_environment' => 'production']))
            ->assertSessionHasErrors('confirm_environment');
        Http::assertNothingSent();

        $this->actingAs($this->admin)->put('/configuracion/empresa', $this->data(['sunat_environment' => 'production', 'confirm_environment' => true]))
            ->assertSessionHasNoErrors();
        $this->assertSame('production', $this->company->fresh()?->settingsOrDefault()->sunat_environment);
    }

    public function test_gre_credentials_are_sent_together_and_never_stored(): void
    {
        $this->actingAs($this->admin)->put('/configuracion/empresa', $this->data(['gre_client_id' => 'solo-id']))
            ->assertSessionHasErrors('gre_client_secret');

        $this->actingAs($this->admin)->put('/configuracion/empresa', $this->data(['gre_client_id' => 'test-id-123', 'gre_client_secret' => 'SECRETO-GRE-9z']))
            ->assertSessionHasNoErrors();

        $this->assertSame('SECRETO-GRE-9z', $this->puts()[0]['client_secret']);
        foreach (['companies', 'company_settings', 'activity_log', 'api_integrations', 'api_connection_logs'] as $table) {
            $this->assertStringNotContainsString('SECRETO-GRE-9z', (string) json_encode(DB::table($table)->get()), "Quedó en {$table}");
        }
        $this->actingAs($this->admin)->get('/configuracion/empresa')->assertDontSee('SECRETO-GRE-9z');
    }

    public function test_partial_failure_reports_what_was_saved(): void
    {
        $this->regimeFails = true;

        $this->actingAs($this->admin)->put('/configuracion/empresa', $this->data(['tax_regime' => 'rer']))
            ->assertSessionHasErrors(['api' => 'La API no aceptó el régimen tributario: Régimen no permitido. Sí se guardaron los datos de la empresa.']);

        $company = $this->company->fresh();
        $this->assertSame('NUEVA RAZÓN SOCIAL SAC', $company?->business_name);
        $this->assertSame('general', $company?->settingsOrDefault()->tax_regime);
    }

    public function test_only_users_with_permission_can_update(): void
    {
        $seller = $this->companyUser(SystemRole::Seller, $this->company);

        $this->actingAs($seller)->put('/configuracion/empresa', $this->data())->assertForbidden();
        Http::assertNothingSent();
    }
}
