<?php

namespace App\Domain\Company\Services;

use App\Domain\Company\Enums\IntegrationStatus;
use App\Domain\Company\Models\ApiConnectionLog;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Integrations\SunatApi\ConfigurationApi;
use App\Integrations\SunatApi\Exceptions\ApiAuthenticationException;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\Mapping\RemoteCompany;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Integrations\SunatApi\SunatApiCredentials;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Credenciales de la API por empresa (docs/analisis/05 §2, §8).
 * Regla: se validan contra la API ANTES de reemplazar las vigentes.
 */
class IntegrationCredentialService
{
    public function __construct(
        private readonly SunatApiClientFactory $factory,
        private readonly CompanyContext $context,
    ) {}

    /**
     * Guarda las credenciales si la API las acepta. Con $apiSecret null se
     * conserva el secret vigente (el formulario nunca lo muestra).
     */
    public function save(
        Company $company,
        User $user,
        string $baseUrl,
        #[SensitiveParameter] string $apiKey,
        #[SensitiveParameter] ?string $apiSecret,
    ): RemoteCompany {
        $current = $this->integration($company);
        $secret = $apiSecret ?? $current?->api_secret;

        if ($secret === null || $secret === '') {
            throw ValidationException::withMessages(['api_secret' => 'Ingresa el API SECRET.']);
        }

        $credentials = new SunatApiCredentials($baseUrl, $apiKey, $secret);
        $started = hrtime(true);

        try {
            $remote = (new ConfigurationApi($this->factory->forCredentials($credentials)))->company();
        } catch (ApiAuthenticationException $e) {
            $this->logConnection($company, $user, 'validacion', 'credenciales_invalidas', 401, $started, $e->getMessage());

            throw ValidationException::withMessages(['api_key' => 'La API rechazó las credenciales: '.$e->getMessage()]);
        } catch (SunatApiException $e) {
            $this->logConnection($company, $user, 'validacion', $e->errorCode, $e->httpStatus, $started, $e->getMessage());

            throw ValidationException::withMessages(['base_url' => $e->getMessage()]);
        }

        // Las credenciales mandan: si son de otro RUC, la empresa toma ese RUC
        // al sincronizar. Solo se rechaza si ese RUC ya es otra empresa aquí.
        if ($remote->ruc !== null && ConfigurationSyncService::rucTakenByAnother($company, $remote->ruc)) {
            $this->logConnection($company, $user, 'validacion', 'ruc_en_uso', 200, $started, "RUC de la API: {$remote->ruc}");

            throw ValidationException::withMessages([
                'api_key' => "Estas credenciales son del RUC {$remote->ruc}, que ya está registrado como otra empresa en este sistema. Cámbiate a esa empresa para usarlas.",
            ]);
        }

        DB::transaction(function () use ($company, $user, $baseUrl, $apiKey, $secret, $current, $started): void {
            $this->context->run($company, function () use ($company, $user, $baseUrl, $apiKey, $secret, $current, $started): void {
                $integration = $current ?? new ApiIntegration(['company_id' => $company->id]);
                $keyChanged = $current === null || $current->api_key !== $apiKey || $current->api_secret !== $secret;

                $integration->fill([
                    'base_url' => $baseUrl,
                    'api_key' => $apiKey,
                    'api_key_last4' => substr($apiKey, -4),
                    'api_secret' => $secret,
                    'credential_version' => ($current !== null ? $current->credential_version : 0) + ($keyChanged ? 1 : 0),
                    'status' => IntegrationStatus::Connected,
                    'last_validated_at' => now(),
                    'last_error_code' => null,
                    'last_error_message' => null,
                ])->save();

                $this->logConnection($company, $user, 'validacion', 'ok', 200, $started, 'Credenciales validadas');

                activity('integracion')->performedOn($integration)->causedBy($user)->event('updated')
                    ->withProperties(['api_key' => '…'.substr($apiKey, -4), 'base_url' => $baseUrl])
                    ->log($keyChanged ? 'Credenciales de la API actualizadas' : 'Configuración de la API actualizada');
            });
        });

        return $remote;
    }

    /**
     * Prueba de conexión en tres niveles: API viva, credenciales, SUNAT.
     *
     * @return array{api: bool, credentials: bool, sunat: array<string, mixed>|null, message: string}
     */
    public function test(Company $company, User $user): array
    {
        $integration = $this->integration($company)
            ?? throw ValidationException::withMessages(['api_key' => 'Primero registra las credenciales.']);
        $client = $this->factory->forCredentials($integration->credentials());
        $api = new ConfigurationApi($client);
        $started = hrtime(true);
        $result = ['api' => false, 'credentials' => false, 'sunat' => null, 'message' => ''];

        try {
            $client->health();
            $result['api'] = true;
            $api->company();
            $result['credentials'] = true;
            $result['sunat'] = $api->sunatStatus();
            $result['message'] = 'Conexión correcta.';
            $status = IntegrationStatus::Connected;
            $code = 'ok';
        } catch (ApiAuthenticationException $e) {
            $result['message'] = $e->getMessage();
            $status = IntegrationStatus::InvalidCredentials;
            $code = 'credenciales_invalidas';
        } catch (SunatApiException $e) {
            $result['message'] = $e->getMessage();
            // Si las credenciales ya respondieron bien, el fallo es de SUNAT o parcial.
            $status = $result['credentials'] ? IntegrationStatus::Connected : IntegrationStatus::ConnectionError;
            $code = $e->errorCode;
        }

        $this->context->run($company, function () use ($integration, $status, $code, $result, $company, $user, $started): void {
            $integration->forceFill([
                'status' => $status,
                'last_validated_at' => $result['credentials'] ? now() : $integration->last_validated_at,
                'last_error_code' => $code === 'ok' ? null : $code,
                'last_error_message' => $code === 'ok' ? null : mb_substr($result['message'], 0, 500),
            ])->save();

            $this->logConnection($company, $user, 'prueba', $code, null, $started, $result['message']);
        });

        return $result;
    }

    /**
     * Regenera el par en la API y lo guarda (docs/analisis/05 §8). Mientras
     * dura, la integración queda bloqueada para los envíos.
     */
    public function regenerate(Company $company, User $user): void
    {
        $integration = $this->integration($company)
            ?? throw ValidationException::withMessages(['api_key' => 'Primero registra las credenciales.']);

        $this->context->run($company, fn () => $integration->forceFill(['locked_until' => now()->addMinutes(2)])->save());
        $started = hrtime(true);

        try {
            $pair = (new ConfigurationApi($this->factory->forCredentials($integration->credentials())))->regenerateCredentials();
        } catch (SunatApiException $e) {
            $this->context->run($company, function () use ($integration, $company, $user, $started, $e): void {
                $integration->forceFill(['locked_until' => null])->save();
                $this->logConnection($company, $user, 'rotacion', $e->errorCode, $e->httpStatus, $started, $e->getMessage());
            });

            throw ValidationException::withMessages(['api_key' => $e->getMessage()]);
        }

        // El par anterior ya no sirve: se guarda el nuevo aunque la
        // revalidación posterior falle (se informa en el estado).
        $this->context->run($company, function () use ($integration, $pair, $company, $user, $started): void {
            DB::transaction(function () use ($integration, $pair, $company, $user, $started): void {
                $integration->forceFill([
                    'api_key' => $pair['api_key'],
                    'api_key_last4' => substr($pair['api_key'], -4),
                    'api_secret' => $pair['api_secret'],
                    'credential_version' => $integration->credential_version + 1,
                    'locked_until' => null,
                ])->save();

                $this->logConnection($company, $user, 'rotacion', 'ok', 200, $started, 'Credenciales regeneradas');

                activity('integracion')->performedOn($integration)->causedBy($user)->event('rotated')
                    ->withProperties(['api_key' => '…'.substr($pair['api_key'], -4)])
                    ->log('Credenciales de la API regeneradas');
            });
        });

        $this->test($company, $user);
    }

    public function integration(Company $company): ?ApiIntegration
    {
        return ApiIntegration::withoutGlobalScope('company')->where('company_id', $company->id)->first();
    }

    private function logConnection(
        Company $company,
        User $user,
        string $kind,
        string $result,
        ?int $httpStatus,
        int|float $started,
        string $message,
    ): void {
        $this->context->run($company, fn () => ApiConnectionLog::create([
            'kind' => $kind,
            'result' => $result,
            'http_status' => $httpStatus,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'message' => mb_substr($message, 0, 500),
            'user_id' => $user->id,
        ]));
    }
}
