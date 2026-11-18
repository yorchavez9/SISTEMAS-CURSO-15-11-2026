<?php

namespace App\Integrations\SunatApi;

use App\Integrations\SunatApi\Exceptions\ApiAuthenticationException;
use App\Integrations\SunatApi\Exceptions\ApiUnavailableException;
use App\Integrations\SunatApi\Exceptions\ApiValidationException;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente HTTP de la API SUNAT con credenciales dinámicas por empresa
 * (docs/analisis/05 §7).
 *
 * - Autenticación: cabeceras X-Api-Key / X-Api-Secret.
 * - Errores normalizados en excepciones con mensajes aptos para el usuario.
 * - Los logs registran método, ruta, estado y duración: nunca cabeceras ni
 *   cuerpos (pueden contener secretos).
 * - No reintenta automáticamente: cada caso de uso decide (un POST de
 *   emisión no se reintenta a ciegas).
 */
class SunatApiClient
{
    public function __construct(private readonly SunatApiCredentials $credentials) {}

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(string $path, array $query = []): ApiResponse
    {
        return $this->send('GET', $path, fn (PendingRequest $request) => $request->get($this->url($path), $query));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers  cabeceras adicionales (p. ej. idempotencia)
     */
    public function post(string $path, array $data = [], array $headers = []): ApiResponse
    {
        return $this->send('POST', $path, fn (PendingRequest $request) => $request->withHeaders($headers)->post($this->url($path), $data));
    }

    /**
     * Descarga binaria (XML, CDR, PDF). Si la API responde JSON con error,
     * se normaliza igual que el resto de las llamadas.
     *
     * @param  array<string, mixed>  $query
     * @return array{content: string, mime: string|null}
     */
    public function download(string $path, array $query = []): array
    {
        return $this->binary('GET', $path, $query);
    }

    /**
     * Descarga binaria con cuerpo JSON (POST /consultar-cdr, #204).
     *
     * @param  array<string, mixed>  $data
     * @return array{content: string, mime: string|null}
     */
    public function downloadPost(string $path, array $data): array
    {
        return $this->binary('POST', $path, $data);
    }

    /**
     * Descarga GET escrita directo a disco (archivos grandes: ZIP contable).
     *
     * @param  array<string, mixed>  $query
     * @return array{mime: string|null, size: int}
     */
    public function downloadToFile(string $path, array $query, string $target): array
    {
        $started = hrtime(true);

        try {
            $response = $this->request(true)->accept('*/*')
                ->timeout((int) config('sunat_api.timeouts.download', 300))
                ->sink($target)
                ->get($this->url($path), $query);
        } catch (ConnectionException) {
            $this->log('GET', $path, null, $started);
            @unlink($target);

            throw new ApiUnavailableException('No se pudo conectar con la API SUNAT para descargar el archivo.', errorCode: 'error_conexion');
        }

        $this->log('GET', $path, $response->status(), $started);
        $mime = $response->header('Content-Type') ?: null;

        if (! $response->successful() || ($mime !== null && str_contains($mime, 'json'))) {
            $json = json_decode((string) @file_get_contents($target), true) ?? $response->json();
            @unlink($target);
            $api = ApiResponse::fromJson($response->status(), is_array($json) ? $json : null);

            throw new SunatApiException($api->message !== '' ? $api->message : 'La API no entregó el archivo.', $response->status());
        }

        // Respaldo por si el transporte no escribió el sink (respuestas simuladas).
        if (! is_file($target) || filesize($target) === 0) {
            file_put_contents($target, $response->body());
        }

        return ['mime' => $mime, 'size' => (int) filesize($target)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{content: string, mime: string|null}
     */
    private function binary(string $method, string $path, array $data): array
    {
        $started = hrtime(true);

        try {
            $request = $this->request(true)->accept('*/*');
            $response = $method === 'POST' ? $request->post($this->url($path), $data) : $request->get($this->url($path), $data);
        } catch (ConnectionException) {
            $this->log($method, $path, null, $started);

            throw new ApiUnavailableException('No se pudo conectar con la API SUNAT para descargar el archivo.', errorCode: 'error_conexion');
        }

        $this->log($method, $path, $response->status(), $started);
        $mime = $response->header('Content-Type') ?: null;

        if (! $response->successful() || ($mime !== null && str_contains($mime, 'json'))) {
            $json = $response->json();
            $api = ApiResponse::fromJson($response->status(), is_array($json) ? $json : null);

            throw new SunatApiException($api->message !== '' ? $api->message : 'La API no entregó el archivo.', $response->status());
        }

        return ['content' => $response->body(), 'mime' => $mime];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function put(string $path, array $data = []): ApiResponse
    {
        return $this->send('PUT', $path, fn (PendingRequest $request) => $request->put($this->url($path), $data));
    }

    public function delete(string $path): ApiResponse
    {
        return $this->send('DELETE', $path, fn (PendingRequest $request) => $request->delete($this->url($path)));
    }

    /**
     * Envío multipart (certificado, logo). El archivo se transmite como
     * stream y no se guarda en el servidor del sistema.
     *
     * @param  array<string, string>  $fields
     * @param  array<string, array{contents: resource|string, filename: string}>  $files
     */
    public function postMultipart(string $path, array $fields, array $files): ApiResponse
    {
        return $this->send('POST', $path, function (PendingRequest $request) use ($path, $fields, $files) {
            foreach ($files as $name => $file) {
                $request = $request->attach($name, $file['contents'], $file['filename']);
            }

            return $request->asMultipart()->post($this->url($path), $fields);
        });
    }

    /**
     * GET /api/health (público, fuera de /v1).
     */
    public function health(): ApiResponse
    {
        $url = preg_replace('#/v\d+/?$#', '', rtrim($this->credentials->baseUrl, '/')).'/health';

        return $this->send('GET', '/health', fn (PendingRequest $request) => $request->get($url), expectsEnvelope: false, authenticated: false);
    }

    private function url(string $path): string
    {
        return rtrim($this->credentials->baseUrl, '/').'/'.ltrim($path, '/');
    }

    private function request(bool $authenticated): PendingRequest
    {
        $request = Http::acceptJson()
            ->withoutRedirecting()
            ->connectTimeout((int) config('sunat_api.timeouts.connect', 5))
            ->timeout((int) config('sunat_api.timeouts.request', 30));

        return $authenticated
            ? $request->withHeaders([
                'X-Api-Key' => $this->credentials->apiKey,
                'X-Api-Secret' => $this->credentials->apiSecret,
            ])
            : $request;
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(string $method, string $path, callable $call, bool $expectsEnvelope = true, bool $authenticated = true): ApiResponse
    {
        $started = hrtime(true);

        try {
            $response = $call($this->request($authenticated));
        } catch (ConnectionException) {
            $this->log($method, $path, null, $started);

            throw new ApiUnavailableException(
                'No se pudo conectar con la API SUNAT. Verifica la URL o inténtalo nuevamente en unos minutos.',
                errorCode: 'error_conexion',
            );
        }

        $this->log($method, $path, $response->status(), $started);

        $json = $response->json();
        $api = ApiResponse::fromJson($response->status(), is_array($json) ? $json : null);

        if ($response->successful() && ($api->ok || ! $expectsEnvelope)) {
            return $api;
        }

        $message = $api->message !== '' ? $api->message : 'La API SUNAT respondió con un error.';

        throw match (true) {
            $response->status() === 401 => new ApiAuthenticationException($message, 401, errorCode: 'credenciales_invalidas'),
            $response->status() === 422 || $api->errors !== [] => new ApiValidationException($message, $response->status(), $api->errors, 'validacion'),
            $response->serverError() => new ApiUnavailableException(
                'La API SUNAT no está disponible en este momento ('.$response->status().').',
                $response->status(),
                errorCode: 'api_no_disponible',
            ),
            default => new SunatApiException($message, $response->status()),
        };
    }

    private function log(string $method, string $path, ?int $status, int|float $started): void
    {
        Log::channel(config('logging.default'))->info('sunat_api', [
            'method' => $method,
            'path' => '/'.ltrim($path, '/'),
            'status' => $status,
            'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);
    }
}
