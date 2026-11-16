<?php

namespace Tests\Feature\Security;

use App\Domain\Security\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_recorded_in_the_company_history()
    {
        $user = $this->companyUser(SystemRole::Seller);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()?->last_login_at);
        $this->assertDatabaseHas('activity_log', [
            'company_id' => $user->default_company_id,
            'causer_id' => $user->id,
            'event' => 'login',
            'description' => 'Inicio de sesión',
        ]);
    }

    public function test_login_without_active_company_is_recorded_without_company()
    {
        $user = $this->companyUser(SystemRole::Seller, active: false);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertDatabaseHas('activity_log', [
            'company_id' => null,
            'causer_id' => $user->id,
            'event' => 'login',
        ]);
    }
}
