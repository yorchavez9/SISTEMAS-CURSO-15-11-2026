<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Salud para monitores externos (docs/analisis/11 §1): GET /salud con
 * el encabezado `X-Health-Token` (o `?token=`). Sin HEALTH_TOKEN configurado
 * la ruta no existe (404). 200 si todo lo crítico está bien; 503 si no.
 * No expone datos de empresas ni secretos.
 */
class HealthController extends Controller
{
    public const HEARTBEAT_KEY = 'scheduler:heartbeat';

    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('app.health_token');
        $given = (string) ($request->header('X-Health-Token') ?? $request->query('token', ''));
        abort_if($token === '' || ! hash_equals($token, $given), 404);

        $checks = [
            'base_de_datos' => $this->check(true, function () {
                $started = hrtime(true);
                DB::select('select 1');

                return ['ms' => (int) ((hrtime(true) - $started) / 1_000_000)];
            }),
            'cache' => $this->check(true, function () {
                Cache::put('health:probe', $value = bin2hex(random_bytes(4)), 30);

                return Cache::get('health:probe') === $value ? [] : throw new \RuntimeException('No devuelve lo escrito.');
            }),
            'almacenamiento' => $this->check(true, function () {
                Storage::disk('local')->put('health/probe.txt', 'ok');
                Storage::disk('local')->delete('health/probe.txt');

                return [];
            }),
            'cola' => $this->check(true, function () {
                $pending = DB::table('jobs')->count();
                $oldest = DB::table('jobs')->min('created_at');
                $age = $oldest !== null ? now()->getTimestamp() - (int) $oldest : 0;
                $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

                if ($age > (int) config('app.health_queue_max_age', 600)) {
                    throw new \RuntimeException("Hay trabajos esperando hace {$age} s: ¿el worker está detenido?");
                }

                return ['pendientes' => $pending, 'mas_antiguo_s' => $age, 'fallidos_24h' => $failed];
            }),
            'programador' => $this->check(true, function () {
                $beat = Cache::get(self::HEARTBEAT_KEY);
                $age = is_numeric($beat) ? now()->getTimestamp() - (int) $beat : null;

                if ($age === null || $age > 180) {
                    throw new \RuntimeException('El programador de tareas no corre (falta el cron de schedule:run).');
                }

                return ['ultimo_latido_s' => $age];
            }),
            // No crítico: si la API cae, el sistema sigue vendiendo (los
            // comprobantes quedan por emitir).
            'api_sunat' => $this->check(false, fn () => Cache::remember('health:api', 300, function () {
                $base = (string) config('sunat_api.default_base_url');
                $url = preg_replace('#/v\d+/?$#', '', rtrim($base, '/')).'/health';
                $response = Http::timeout(5)->acceptJson()->get($url);

                return $response->successful() ? ['http' => $response->status()] : throw new \RuntimeException("HTTP {$response->status()}");
            })),
        ];

        $healthy = collect($checks)->every(fn (array $c) => $c['ok'] || ! $c['critico']);

        return response()->json([
            'estado' => $healthy ? 'ok' : 'falla',
            'momento' => now()->toIso8601String(),
            'verificaciones' => $checks,
        ], $healthy ? 200 : 503);
    }

    /**
     * @param  callable(): array<string, mixed>  $probe
     * @return array{ok: bool, critico: bool, detalle?: array<string, mixed>, error?: string}
     */
    private function check(bool $critical, callable $probe): array
    {
        try {
            return ['ok' => true, 'critico' => $critical, 'detalle' => $probe()];
        } catch (Throwable $e) {
            return ['ok' => false, 'critico' => $critical, 'error' => mb_substr($e->getMessage(), 0, 200)];
        }
    }
}
