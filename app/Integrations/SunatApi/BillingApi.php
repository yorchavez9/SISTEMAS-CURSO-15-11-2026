<?php

namespace App\Integrations\SunatApi;

use App\Integrations\SunatApi\Mapping\RemoteDocument;
use App\Integrations\SunatApi\Mapping\ResponseMapper;

/**
 * Emisión y seguimiento de comprobantes (facturas #46–#81, boletas #85–#99).
 * `$resource` es el recurso REST: `facturas` o `boletas`.
 */
class BillingApi
{
    public function __construct(private readonly SunatApiClient $client) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    public function create(string $resource, array $payload, array $headers = []): RemoteDocument
    {
        return ResponseMapper::document($this->client->post('/'.$resource, $payload, $headers)->item());
    }

    public function show(string $resource, int $apiId): RemoteDocument
    {
        // Las guías se consultan por ticket: GET /guias-remision/{id}/estado (#169).
        $path = $resource === 'guias-remision' ? "/{$resource}/{$apiId}/estado" : "/{$resource}/{$apiId}";

        return ResponseMapper::document($this->client->get($path)->item());
    }

    /**
     * Corrige un comprobante no aceptado; la API lo reenvía (#75, #96, #118, #131).
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(string $resource, int $apiId, array $payload): RemoteDocument
    {
        return ResponseMapper::document($this->client->put("/{$resource}/{$apiId}", $payload)->item());
    }

    /** Elimina una boleta no aceptada (#97). */
    public function delete(string $resource, int $apiId): void
    {
        $this->client->delete("/{$resource}/{$apiId}");
    }

    /** Envío manual a SUNAT (#66, #102). */
    public function send(string $resource, int $apiId): RemoteDocument
    {
        $response = $this->client->post("/{$resource}/{$apiId}/enviar");

        return ResponseMapper::document($response->item());
    }

    /**
     * XML (#76), CDR (#77) o PDF (#78–#81).
     *
     * @param  array<string, string>  $query
     * @return array{content: string, mime: string|null}
     */
    public function download(string $resource, int $apiId, string $kind, array $query = []): array
    {
        return $this->client->download("/{$resource}/{$apiId}/{$kind}", $query);
    }
}
