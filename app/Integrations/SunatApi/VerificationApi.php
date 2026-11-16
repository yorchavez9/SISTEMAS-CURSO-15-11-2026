<?php

namespace App\Integrations\SunatApi;

use App\Integrations\SunatApi\Mapping\RemoteCpeStatus;
use App\Integrations\SunatApi\Mapping\ResponseMapper;

/**
 * Consultas directas a SUNAT a través de la API (#200–#204).
 */
class VerificationApi
{
    public function __construct(private readonly SunatApiClient $client) {}

    /**
     * @param  array{ruc_emisor: string, tipo_doc: string, serie: string, correlativo: int, fecha_emision: string, monto_total: string}  $query
     */
    public function cpe(array $query): RemoteCpeStatus
    {
        return ResponseMapper::cpe($this->client->get('/consultar-cpe', $query)->item());
    }

    /**
     * CDR archivado en SUNAT (ZIP).
     *
     * @param  array{ruc_emisor: string, tipo_doc: string, serie: string, correlativo: string}  $data
     * @return array{content: string, mime: string|null}
     */
    public function cdr(array $data): array
    {
        return $this->client->downloadPost('/consultar-cdr', $data);
    }
}
