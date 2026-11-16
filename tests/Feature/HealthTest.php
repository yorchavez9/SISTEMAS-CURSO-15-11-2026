<?php

namespace Tests\Feature;

use App\Http\Controllers\HealthController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['app.health_token' => 'token-de-monitoreo']);
        Cache::put(HealthController::HEARTBEAT_KEY, now()->timestamp);
        Http::fake(['*/api/health' => fn () => $this->apiUp ? Http::response(['estado' => 'ok']) : Http::response('caída', 503)]);
    }

    private bool $apiUp = true;

    public function test_requires_the_token_and_is_disabled_without_one(): void
    {
        $this->get('/salud')->assertNotFound();
        $this->get('/salud', ['X-Health-Token' => 'otro'])->assertNotFound();

        config(['app.health_token' => null]);
        $this->get('/salud', ['X-Health-Token' => ''])->assertNotFound();
    }

    public function test_healthy_system(): void
    {
        $this->get('/salud', ['X-Health-Token' => 'token-de-monitoreo'])
            ->assertOk()
            ->assertJsonPath('estado', 'ok')
            ->assertJsonPath('verificaciones.base_de_datos.ok', true)
            ->assertJsonPath('verificaciones.cola.detalle.pendientes', 0)
            ->assertJsonPath('verificaciones.api_sunat.ok', true);
    }

    public function test_stopped_scheduler_or_stuck_queue_fail_but_api_down_does_not(): void
    {
        Cache::forget(HealthController::HEARTBEAT_KEY);
        $this->get('/salud?token=token-de-monitoreo')->assertStatus(503)
            ->assertJsonPath('verificaciones.programador.ok', false);

        Cache::put(HealthController::HEARTBEAT_KEY, now()->timestamp);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subHour()->timestamp, 'created_at' => now()->subHour()->timestamp]);
        $this->get('/salud?token=token-de-monitoreo')->assertStatus(503)
            ->assertJsonPath('verificaciones.cola.ok', false);

        DB::table('jobs')->delete();
        Cache::forget('health:api');
        $this->apiUp = false;
        $this->get('/salud?token=token-de-monitoreo')->assertOk()
            ->assertJsonPath('verificaciones.api_sunat.ok', false)
            ->assertJsonPath('verificaciones.api_sunat.critico', false);
    }
}
