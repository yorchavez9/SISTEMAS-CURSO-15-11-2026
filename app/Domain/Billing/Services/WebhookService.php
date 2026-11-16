<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\SunatBatch;
use App\Domain\Billing\Models\WebhookEvent;
use App\Domain\Company\Models\ApiIntegration;
use App\Models\User;
use Illuminate\Support\Str;
use Throwable;

/**
 * Webhook de la API. La colección no documenta eventos, payload ni firma:
 * la notificación se trata como un AVISO y el estado se vuelve a consultar
 * con GET (fuente confiable). Se autentica con un token por empresa en la
 * URL; solo se guarda su hash.
 */
class WebhookService
{
    private const MAX_REFRESH = 50;

    public function __construct(
        private readonly ElectronicDocumentService $documents,
        private readonly BatchService $batches,
    ) {}

    /**
     * Genera (o regenera) el token. Devuelve el token en claro UNA vez.
     */
    public function enable(ApiIntegration $integration, User $user): string
    {
        $token = Str::random(48);
        $integration->forceFill([
            'webhook_token_hash' => hash('sha256', $token),
            'webhook_token_last4' => substr($token, -4),
            'webhook_enabled_at' => now(),
        ])->save();

        activity('configuracion')->performedOn($integration)->causedBy($user)->event('updated')->log('Webhook de la API activado o regenerado');

        return $token;
    }

    public function disable(ApiIntegration $integration, User $user): void
    {
        $integration->forceFill(['webhook_token_hash' => null, 'webhook_token_last4' => null, 'webhook_enabled_at' => null])->save();
        activity('configuracion')->performedOn($integration)->causedBy($user)->event('updated')->log('Webhook de la API desactivado');
    }

    public static function tokenMatches(?ApiIntegration $integration, string $token): bool
    {
        return $integration !== null
            && $integration->webhook_token_hash !== null
            && hash_equals($integration->webhook_token_hash, hash('sha256', $token));
    }

    /**
     * Procesa el aviso: vuelve a consultar lo que menciona; si no reconoce
     * nada, consulta los comprobantes y lotes pendientes de la empresa.
     */
    public function process(WebhookEvent $event): void
    {
        $payload = $event->payload ?? [];
        $documents = $this->matchDocuments($payload);
        $batches = $this->matchBatches($payload);
        $fallback = $documents === [] && $batches === [];

        if ($fallback) {
            $documents = ElectronicDocument::query()->whereNotNull('api_id')
                ->whereIn('status', [ElectronicStatus::Registered->value, ElectronicStatus::NeedsReview->value])
                ->orderBy('id')->limit(self::MAX_REFRESH)->get()->values()->all();
            $batches = SunatBatch::query()->whereNotNull('api_id')
                ->whereIn('status', [ElectronicStatus::Registered->value, ElectronicStatus::NeedsReview->value])
                ->orderBy('id')->limit(self::MAX_REFRESH)->get()->values()->all();
        }

        $refreshed = 0;
        foreach ($documents as $document) {
            try {
                $this->documents->refresh($document);
                $refreshed++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        foreach ($batches as $batch) {
            try {
                $this->batches->refresh($batch);
                $refreshed++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        $event->forceFill([
            'processed_at' => now(),
            'result' => ($fallback ? 'Aviso sin referencia reconocible: se consultaron los pendientes. ' : '')."Consultados: {$refreshed}.",
        ])->save();
    }

    /**
     * Busca referencias en claves habituales (SUPUESTO: payload no documentado).
     *
     * @param  array<string, mixed>  $payload
     * @return list<ElectronicDocument>
     */
    private function matchDocuments(array $payload): array
    {
        $data = $this->flatten($payload);
        $query = ElectronicDocument::query()->whereNotNull('api_id');

        $ids = array_values(array_filter(array_map(fn ($k) => $data[$k] ?? null, ['comprobante_id', 'documento_id', 'id']), 'is_numeric'));
        if ($ids !== []) {
            $found = (clone $query)->whereIn('api_id', array_map('intval', $ids))->get()->values()->all();
            if ($found !== []) {
                return array_values($found);
            }
        }

        if (isset($data['serie'], $data['correlativo']) && is_numeric($data['correlativo'])) {
            return array_values((clone $query)->where('series', (string) $data['serie'])->where('number', (int) $data['correlativo'])->get()->all());
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<SunatBatch>
     */
    private function matchBatches(array $payload): array
    {
        $data = $this->flatten($payload);

        if (isset($data['ticket']) && is_scalar($data['ticket'])) {
            return array_values(SunatBatch::query()->where('ticket', (string) $data['ticket'])->whereNotNull('api_id')->get()->all());
        }

        return [];
    }

    /**
     * Aplana un nivel (`datos`, `data`, `comprobante`…) para buscar claves.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function flatten(array $payload): array
    {
        $flat = $payload;
        foreach (['datos', 'data', 'comprobante', 'documento', 'payload'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                $flat = array_merge($payload[$key], $flat);
            }
        }

        return $flat;
    }
}
