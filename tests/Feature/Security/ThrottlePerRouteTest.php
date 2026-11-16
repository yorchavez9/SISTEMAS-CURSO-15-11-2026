<?php

namespace Tests\Feature\Security;

use App\Domain\Security\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThrottlePerRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_route_has_its_own_rate_limit_counter(): void
    {
        $user = $this->companyUser(SystemRole::Administrator);

        // 30/min en la página de reportes fiscales…
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($user)->get('/reportes/fiscales')->assertOk();
        }
        $this->actingAs($user)->get('/reportes/fiscales')->assertStatus(429);

        // …no consume el cupo de otra ruta limitada del mismo usuario.
        $this->actingAs($user)->post('/reportes/fiscales/exportar', ['reporte' => 'notas', 'format' => 'pdf'])
            ->assertSessionHasErrors('format');
    }
}
