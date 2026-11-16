<?php

namespace App\Integrations\SunatApi;

use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\Mapping\RemoteBranch;
use App\Integrations\SunatApi\Mapping\RemoteCompany;
use App\Integrations\SunatApi\Mapping\RemoteSeries;
use App\Integrations\SunatApi\Mapping\ResponseMapper;

/**
 * Operaciones de configuración de la API. Rutas y cuerpos tomados de la
 * colección de Postman (número de solicitud entre paréntesis).
 */
class ConfigurationApi
{
    public function __construct(private readonly SunatApiClient $client) {}

    public function client(): SunatApiClient
    {
        return $this->client;
    }

    /** GET /empresa (#3). También sirve para validar credenciales. */
    public function company(): RemoteCompany
    {
        return ResponseMapper::company($this->client->get('empresa')->item());
    }

    /**
     * PUT /empresa (#5, #33–#37). Solo se envían los campos indicados.
     *
     * @param  array<string, mixed>  $fields
     */
    public function updateCompany(array $fields): RemoteCompany
    {
        $item = $this->client->put('empresa', $fields)->item();

        return $item !== [] ? ResponseMapper::company($item) : $this->company();
    }

    /**
     * POST /empresa/certificado (#7): certificado + contrasena_certificado.
     *
     * @param  resource|string  $contents
     */
    public function uploadCertificate($contents, string $filename, string $password): ApiResponse
    {
        return $this->client->postMultipart(
            'empresa/certificado',
            ['contrasena_certificado' => $password],
            ['certificado' => ['contents' => $contents, 'filename' => $filename]],
        );
    }

    /**
     * POST /empresa/credenciales/regenerar (#9). Devuelve el par nuevo.
     * SUPUESTO: la respuesta trae `api_key` y `api_secret` (como POST
     * /registro, #1). Si no los trae se lanza excepción y nada se guarda.
     *
     * @return array{api_key: string, api_secret: string}
     */
    public function regenerateCredentials(): array
    {
        $data = $this->client->post('empresa/credenciales/regenerar')->item();
        $data = is_array($data['credenciales'] ?? null) ? $data['credenciales'] : $data;

        $key = $data['api_key'] ?? $data['x_api_key'] ?? null;
        $secret = $data['api_secret'] ?? $data['x_api_secret'] ?? null;

        if (! is_string($key) || $key === '' || ! is_string($secret) || $secret === '') {
            throw new SunatApiException(
                'La API no devolvió las credenciales nuevas. Revisa en el panel del proveedor si se regeneraron.',
                errorCode: 'respuesta_inesperada',
            );
        }

        return ['api_key' => $key, 'api_secret' => $secret];
    }

    /** @return list<RemoteBranch> GET /sucursales (#15) */
    public function branches(): array
    {
        return array_map(ResponseMapper::branch(...), $this->client->get('sucursales', ['por_pagina' => 100])->list());
    }

    /**
     * POST /sucursales (#13).
     *
     * @param  array{nombre: string, cod_local: string, direccion: string, ubigeo: string, es_principal: bool, telefono?: string|null, email?: string|null}  $fields
     */
    public function createBranch(array $fields): RemoteBranch
    {
        return ResponseMapper::branch($this->client->post('sucursales', $fields)->item() + $fields);
    }

    /**
     * PUT /sucursales/{id} (#17).
     *
     * @param  array<string, mixed>  $fields
     */
    public function updateBranch(int $apiId, array $fields): void
    {
        $this->client->put("sucursales/{$apiId}", $fields);
    }

    /** DELETE /sucursales/{id} (#18): la API lo impide si tiene comprobantes. */
    public function deleteBranch(int $apiId): void
    {
        $this->client->delete("sucursales/{$apiId}");
    }

    /** @return list<RemoteSeries> GET /series (#20) */
    public function series(): array
    {
        return array_map(ResponseMapper::series(...), $this->client->get('series', ['por_pagina' => 100])->list());
    }

    /**
     * POST /series (#19), en lote.
     *
     * @param  list<array{tipo: string, serie: string, sucursal_id: int, correlativo_inicial?: int}>  $series
     */
    public function createSeries(array $series): void
    {
        $this->client->post('series', ['series' => $series]);
    }

    /** PUT /series/{id} (#22): solo is_active está documentado. */
    public function setSeriesActive(int $apiId, bool $active): void
    {
        $this->client->put("series/{$apiId}", ['is_active' => $active]);
    }

    /** DELETE /series/{id} (#24). */
    public function deleteSeries(int $apiId): void
    {
        $this->client->delete("series/{$apiId}");
    }

    /**
     * GET /sunat/estado (#199): disponible, circuit, fallas, entorno.
     *
     * @return array<string, mixed>
     */
    public function sunatStatus(): array
    {
        return $this->client->get('sunat/estado')->item();
    }

    /**
     * GET /suscripcion/uso (#45).
     *
     * @return array<string, mixed>
     */
    public function usage(): array
    {
        return $this->client->get('suscripcion/uso')->item();
    }
}
