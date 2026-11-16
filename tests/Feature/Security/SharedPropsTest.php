<?php

namespace Tests\Feature\Security;

use App\Domain\Security\PermissionCatalog;
use App\Domain\Security\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Las props compartidas de Inertia llegan al navegador: no deben contener
 * secretos (docs/analisis/11 §1). Esta prueba crecerá con la Fase 4
 * (credenciales de la API).
 */
class SharedPropsTest extends TestCase
{
    use RefreshDatabase;

    private const FORBIDDEN_KEYS = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
        'api_key', 'api_secret', 'sol_pass', 'client_secret', 'contrasena_certificado',
    ];

    public function test_shared_props_do_not_leak_secrets()
    {
        $user = $this->companyUser();

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $page = json_encode($response->viewData('page'), JSON_THROW_ON_ERROR);

        foreach (self::FORBIDDEN_KEYS as $key) {
            $this->assertStringNotContainsString("\"{$key}\"", $page, "La prop «{$key}» no debe enviarse al navegador.");
        }
    }

    public function test_permissions_reflect_the_role_in_the_active_company()
    {
        $this->actingAs($this->companyUser(SystemRole::Cashier))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.permissions', SystemRole::Cashier->permissions())
                ->where('auth.user.two_factor_enabled', false));
    }

    public function test_administrator_receives_the_full_catalog()
    {
        $this->actingAs($this->companyUser())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.permissions', PermissionCatalog::all()));
    }
}
