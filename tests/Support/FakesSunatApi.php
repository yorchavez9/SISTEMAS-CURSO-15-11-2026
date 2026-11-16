<?php

namespace Tests\Support;

use App\Domain\Company\Enums\IntegrationStatus;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Support\Facades\Http;

/**
 * Respuestas fingidas de la API SUNAT.
 *
 * ⚠️ La forma de `datos` es un SUPUESTO (la colección no trae ejemplos de
 * respuesta). Cuando se capturen respuestas reales en beta, reemplazar
 * estos arreglos por fixtures en tests/Fixtures/SunatApi.
 */
trait FakesSunatApi
{
    protected string $apiBase = 'https://sunat.kodevo.es/api/v1';

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function apiCompany(string $ruc, array $overrides = []): array
    {
        return $overrides + [
            'ruc' => $ruc,
            'razon_social' => 'EMPRESA REMOTA S.A.C.',
            'nombre_comercial' => 'Remota',
            'direccion' => 'AV. REMOTA 100',
            'ubigeo' => '150101',
            'departamento' => 'LIMA',
            'provincia' => 'LIMA',
            'distrito' => 'LIMA',
            'telefonos' => ['+51 999 000 111'],
            'emails' => ['remota@example.com'],
            'tax_regime' => 'general',
            'tasa_igv_vigente' => 18,
            'entorno' => 'beta',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function ok(mixed $data, int $status = 200): array
    {
        return ['estado' => 'exito', 'mensaje' => 'OK', 'datos' => $data];
    }

    protected function connectIntegration(Company $company, string $key = 'key-1234', string $secret = 'secret-xyz'): ApiIntegration
    {
        return app(CompanyContext::class)->run($company, fn () => ApiIntegration::create([
            'company_id' => $company->id,
            'base_url' => $this->apiBase,
            'api_key' => $key,
            'api_key_last4' => substr($key, -4),
            'api_secret' => $secret,
            'status' => IntegrationStatus::Connected,
            'last_validated_at' => now(),
        ]));
    }

    protected function fakeInvalidCredentials(): void
    {
        Http::fake([
            $this->apiBase.'/*' => Http::response(['estado' => 'error', 'mensaje' => 'Credenciales de API inválidas.'], 401),
        ]);
    }
}
