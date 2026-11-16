<?php

namespace App\Integrations\SunatApi;

/**
 * Reportes fiscales de la API (#217–#225) y exportación ZIP (#205). La
 * colección no trae ejemplos de respuesta: el JSON se entrega tal cual
 * (`datos` + `meta`) y la interfaz lo muestra de forma genérica.
 */
class FiscalReportsApi
{
    public function __construct(private readonly SunatApiClient $client) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array{data: mixed, meta: array<string, mixed>, message: string}
     */
    public function json(string $path, array $query): array
    {
        $response = $this->client->get($path, $query);

        return ['data' => $response->data, 'meta' => $response->meta, 'message' => $response->message];
    }

    /**
     * Descarga directa a disco (el archivo puede ser grande).
     *
     * @param  array<string, mixed>  $query
     * @return array{mime: string|null, size: int}
     */
    public function file(string $path, array $query, string $target): array
    {
        return $this->client->downloadToFile($path, $query, $target);
    }
}
