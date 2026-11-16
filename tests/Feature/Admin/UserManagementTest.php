<?php

namespace Tests\Feature\Admin;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\SystemRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_sellers_cannot_access_user_management()
    {
        $this->actingAs($this->companyUser(SystemRole::Seller))
            ->get(route('admin.users.index'))
            ->assertForbidden();
    }

    public function test_admin_creates_a_user_in_the_active_company()
    {
        $admin = $this->companyUser();
        $company = Company::query()->findOrFail($admin->default_company_id);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Nuevo Cajero',
                'email' => 'cajero@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'roles' => [SystemRole::Cashier->value],
            ])
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'cajero@example.com')->firstOrFail();

        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($company->users()->whereKey($user->id)->exists());
        $this->assertTrue(app(CompanyContext::class)->run(
            $company,
            fn () => $user->hasRole(SystemRole::Cashier->value),
        ));
    }

    public function test_roles_from_another_company_cannot_be_assigned()
    {
        $admin = $this->companyUser();
        $foreignCompany = Company::factory()->create();
        Role::query()->create([
            'name' => 'Rol ajeno', 'guard_name' => 'web', 'company_id' => $foreignCompany->id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'X',
                'email' => 'x@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'roles' => ['Rol ajeno'],
            ])
            ->assertSessionHasErrors('roles.0');
    }

    public function test_admin_cannot_remove_their_own_access()
    {
        $admin = $this->companyUser();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin->id), [
                'name' => $admin->name,
                'roles' => [SystemRole::Administrator->value],
                'is_active' => false,
            ])
            ->assertSessionHasErrors('is_active');
    }

    public function test_company_keeps_at_least_one_active_administrator()
    {
        $admin = $this->companyUser();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin->id), [
                'name' => $admin->name,
                'roles' => [SystemRole::Seller->value],
                'is_active' => true,
            ])
            ->assertSessionHasErrors('roles');
    }

    public function test_admin_can_demote_another_admin_when_one_remains()
    {
        $admin = $this->companyUser();
        $company = Company::query()->findOrFail($admin->default_company_id);
        $second = $this->companyUser(SystemRole::Administrator, $company);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $second->id), [
                'name' => 'Segundo',
                'roles' => [SystemRole::Supervisor->value],
                'is_active' => false,
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse((bool) $company->users()->whereKey($second->id)->firstOrFail()->getRelationValue('pivot')?->getAttribute('is_active'));
        $this->assertDatabaseHas('activity_log', [
            'company_id' => $company->id,
            'description' => 'Usuario actualizado',
        ]);
    }
}
