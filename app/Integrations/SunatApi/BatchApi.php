<?php

namespace App\Integrations\SunatApi;

use App\Integrations\SunatApi\Mapping\RemoteBatch;
use App\Integrations\SunatApi\Mapping\ResponseMapper;

/**
 * Resúmenes diarios (#135–#144) y comunicaciones de baja (#145–#155).
 * `$resource`: `resumenes` o `anulaciones`.
 */
class BatchApi
{
    public function __construct(private readonly SunatApiClient $client) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    public function create(string $resource, array $payload, array $headers = []): RemoteBatch
    {
        return ResponseMapper::batch($this->client->post('/'.$resource, $payload, $headers)->item());
    }

    /** Estado SUNAT por ticket (#141, #152). */
    public function status(string $resource, int $apiId): RemoteBatch
    {
        return ResponseMapper::batch($this->client->get("/{$resource}/{$apiId}/estado")->item());
    }

    /** Envío manual (#144, #155). */
    public function send(string $resource, int $apiId): RemoteBatch
    {
        return ResponseMapper::batch($this->client->post("/{$resource}/{$apiId}/enviar")->item());
    }

    /**
     * @return array{content: string, mime: string|null}
     */
    public function download(string $resource, int $apiId, string $kind): array
    {
        return $this->client->download("/{$resource}/{$apiId}/{$kind}");
    }
}
