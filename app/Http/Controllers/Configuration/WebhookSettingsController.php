<?php

namespace App\Http\Controllers\Configuration;

use App\Domain\Billing\Services\WebhookService;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Configuración › Integración › Webhook: activa, regenera o desactiva la URL
 * que se registra en el proveedor de la API. El token se muestra una vez.
 */
class WebhookSettingsController extends Controller
{
    public function __construct(
        private readonly WebhookService $webhooks,
        private readonly CompanyContext $context,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('settings.integration.manage'), 403);
        $integration = ApiIntegration::query()->firstOrFail();
        $company = $this->context->companyOrFail();

        $token = $this->webhooks->enable($integration, $this->user($request));
        session()->flash('webhook_url', route('webhooks.sunat-api', ['company' => $company->uuid, 'token' => $token]));
        $this->toast('URL del webhook generada. Cópiala ahora: no se volverá a mostrar completa.');

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('settings.integration.manage'), 403);
        $this->webhooks->disable(ApiIntegration::query()->firstOrFail(), $this->user($request));
        $this->toast('Webhook desactivado: la URL anterior ya no funciona.');

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
