<?php

namespace App\Integrations\SunatApi;

use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\Mapping\RemotePerson;
use App\Integrations\SunatApi\Mapping\ResponseMapper;

/**
 * Consultas de apoyo: documentos de identidad y catálogo de productos
 * SUNAT. Rutas de la colección (#32, #315).
 */
class LookupApi
{
    public function __construct(private readonly SunatApiClient $client) {}

    /**
     * GET /buscar-documento?tipo=&numero= (#32). Null si no se encontró.
     */
    public function document(string $type, string $number): ?RemotePerson
    {
        try {
            $response = $this->client->get('buscar-documento', ['tipo' => $type, 'numero' => $number]);
        } catch (SunatApiException $e) {
            // SUPUESTO: «no encontrado» llega como 404 (o 422 sin detalle).
            if (in_array($e->httpStatus, [404, 422], true) && $e->errors === []) {
                return null;
            }

            throw $e;
        }

        return ResponseMapper::person($response->item(), $type, $number);
    }

    /**
     * GET /catalogos/producto-sunat?q= (#315, #316).
     *
     * @return list<array{code: string, description: string}>
     */
    public function sunatProducts(string $query): array
    {
        return ResponseMapper::sunatProducts($this->client->get('catalogos/producto-sunat', ['q' => $query])->list());
    }
}
