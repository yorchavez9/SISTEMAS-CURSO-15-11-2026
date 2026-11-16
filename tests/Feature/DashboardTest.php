<?php

namespace Tests\Feature;

use App\Domain\Security\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_company_users_can_visit_the_dashboard()
    {
        $this->actingAs($this->companyUser(SystemRole::Seller));

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }
}
