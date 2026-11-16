<?php

namespace App\Http\Controllers\Configuration;

use App\Domain\Billing\Models\WebhookEvent;
use App\Domain\Company\Models\ApiConnectionLog;
use App\Domain\Company\Services\ConfigurationSyncService;
use App\Domain\Company\Services\IntegrationCredentialService;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Configuration\SaveIntegrationRequest;
use App\Integrations\SunatApi\AllowedBaseUrls;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuración › Integración API. El API SECRET nunca se envía a la
 * vista: solo se informa si existe (docs/analisis/05 §1).
 */
class IntegrationController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly IntegrationCredentialService $credentials,
        private readonly ConfigurationSyncService $sync,
    ) {}

    public function edit(): Response
    {
        $integration = $this->credentials->integration($this->context->companyOrFail());

        return Inertia::render('configuration/integration', [
            'integration' => $integration === null ? null : [
                'base_url' => $integration->base_url,
                'api_key_last4' => $integration->api_key_last4,
                'has_secret' => true,
                'status' => $integration->status->value,
                'status_label' => $integration->status->label(),
                'last_validated_at' => $integration->last_validated_at?->toIso8601String(),
                'last_error_message' => $integration->last_error_message,
                'credential_version' => $integration->credential_version,
                'webhook' => [
                    'enabled' => $integration->webhook_token_hash !== null,
                    'token_last4' => $integration->webhook_token_last4,
                    'enabled_at' => $integration->webhook_enabled_at?->toIso8601String(),
                    'events' => WebhookEvent::query()->count(),
                    'last_event_at' => WebhookEvent::query()->latest('id')->value('created_at'),
                ],
            ],
            'webhookUrl' => session('webhook_url'),
            'baseUrls' => AllowedBaseUrls::options(),
            'defaultBaseUrl' => config('sunat_api.default_base_url'),
            'connectionLogs' => ApiConnectionLog::query()
                ->latest('id')
                ->limit(10)
                ->get(['id', 'kind', 'result', 'http_status', 'duration_ms', 'message', 'created_at'])
                ->map(fn (ApiConnectionLog $log) => [
                    'id' => $log->id,
                    'kind' => $log->kind,
                    'result' => $log->result,
                    'http_status' => $log->http_status,
                    'duration_ms' => $log->duration_ms,
                    'message' => $log->message,
                    'created_at' => $log->created_at?->toIso8601String(),
                ]),
            'testResult' => session('integration_test'),
        ]);
    }

    public function update(SaveIntegrationRequest $request): RedirectResponse
    {
        $data = $request->toData();
        /** @var User $user */
        $user = $request->user();

        $company = $this->context->companyOrFail();
        $previousRuc = $company->ruc;
        $this->credentials->save($company, $user, $data['base_url'], $data['api_key'], $data['api_secret']);

        // Con las credenciales guardadas, todo se actualiza con lo que trae la API.
        try {
            $log = $this->sync->syncAll($company, $user);
        } catch (ValidationException $e) {
            $this->toast('Credenciales guardadas, pero no se pudieron traer los datos: '.collect($e->errors())->flatten()->first().' Usa «Sincronizar» para reintentar.', 'warning');

            return to_route('configuration.integration.edit');
        }

        $applied = $log->items()->where('status', 'aplicado')->get();
        $parts = array_filter([
            $applied->where('entity', 'company')->isNotEmpty() ? 'datos de la empresa' : null,
            ($n = $applied->where('entity', 'establishment')->count()) > 0 ? "{$n} sucursal(es)" : null,
            ($n = $applied->where('entity', 'series')->count()) > 0 ? "{$n} serie(s)" : null,
        ]);
        $ruc = $company->fresh()?->ruc;
        $this->toast('Conexión establecida. '.($parts === [] ? 'Los datos ya coincidían con la API.' : 'Actualizado desde la API: '.implode(', ', $parts).'.')
            .($ruc !== $previousRuc ? " La empresa ahora usa el RUC {$ruc}." : ''));

        return to_route('configuration.integration.edit');
    }

    public function test(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('settings.integration.manage'), 403);
        /** @var User $user */
        $user = $request->user();

        $result = $this->credentials->test($this->context->companyOrFail(), $user);

        $this->toast($result['message'], $result['credentials'] ? 'success' : 'error');

        return to_route('configuration.integration.edit')->with('integration_test', $result);
    }

    public function regenerate(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('settings.integration.rotate'), 403);
        /** @var User $user */
        $user = $request->user();

        $this->credentials->regenerate($this->context->companyOrFail(), $user);

        $this->toast('Credenciales regeneradas y guardadas. Las anteriores ya no funcionan.');

        return to_route('configuration.integration.edit');
    }
}
