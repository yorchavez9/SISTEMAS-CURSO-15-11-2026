<?php

namespace Tests\Feature\Company;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\SystemRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
    }

    public function test_user_without_company_is_sent_to_onboarding_on_a_fresh_install()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('companies.create'));
    }

    public function test_first_user_creates_the_company_and_becomes_administrator()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('companies.store'), [
                'ruc' => '20131312955',
                'business_name' => 'Mi Empresa S.A.C.',
                'trade_name' => 'Mi Empresa',
            ])
            ->assertRedirect(route('dashboard'));

        $company = Company::query()->where('ruc', '20131312955')->firstOrFail();

        $this->assertSame('MI EMPRESA S.A.C.', $company->business_name);
        $this->assertSame($company->id, $user->fresh()?->default_company_id);
        $this->assertTrue(app(CompanyContext::class)->run(
            $company,
            fn () => $user->fresh()?->hasRole(SystemRole::Administrator->value) ?? false,
        ));
        $this->assertDatabaseHas('activity_log', [
            'company_id' => $company->id,
            'description' => 'Empresa creada',
        ]);
    }

    public function test_ruc_must_be_valid()
    {
        $this->actingAs(User::factory()->create())
            ->post(route('companies.store'), [
                'ruc' => '20131312954',
                'business_name' => 'Mi Empresa S.A.C.',
            ])
            ->assertSessionHasErrors('ruc');

        $this->assertDatabaseCount('companies', 0);
    }

    public function test_users_cannot_create_companies_once_one_exists()
    {
        Company::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('companies.store'), [
                'ruc' => '20131312955',
                'business_name' => 'Otra empresa',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('companies', ['ruc' => '20131312955']);
    }

    public function test_user_without_company_sees_no_access_page_once_a_company_exists()
    {
        Company::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('companies.no-access'));
    }

    public function test_deactivated_member_loses_access()
    {
        $user = $this->companyUser(SystemRole::Seller, active: false);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('companies.no-access'));
    }
}
