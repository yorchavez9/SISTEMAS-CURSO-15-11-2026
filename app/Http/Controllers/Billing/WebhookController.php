<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Jobs\ProcessSunatWebhookJob;
use App\Domain\Billing\Models\WebhookEvent;
use App\Domain\Billing\Services\WebhookService;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receptor público del webhook: POST /webhooks/sunat-api/{empresa}/{token}.
 * Responde 202 de inmediato; el procesamiento va en cola.
 */
class WebhookController extends Controller
{
    public function __invoke(Request $request, string $company, string $token): JsonResponse
    {
        $model = Company::query()->where('uuid', $company)->first();
        $integration = $model !== null ? ApiIntegration::withoutGlobalScope('company')->where('company_id', $model->id)->first() : null;

        if ($model === null || ! WebhookService::tokenMatches($integration, $token)) {
            return response()->json(['estado' => 'error', 'mensaje' => 'No autorizado.'], 401);
        }

        $payload = $request->json()->all();
        $encoded = json_encode($payload);

        $event = WebhookEvent::withoutGlobalScope('company')->create([
            'company_id' => $model->id,
            'ip' => $request->ip(),
            // Se guarda acotado: solo para auditoría.
            'payload' => is_string($encoded) && strlen($encoded) <= 20000 ? $payload : ['truncado' => true],
        ]);

        ProcessSunatWebhookJob::dispatch($event->id, $model->id);

        return response()->json(['estado' => 'exito', 'mensaje' => 'Recibido'], 202);
    }
}
