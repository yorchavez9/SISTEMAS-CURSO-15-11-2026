<?php

namespace Tests\Feature\Company;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\SystemRole;
use App\Http\Middleware\EnsureCompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Aislamiento multiempresa (docs/analisis/11 §3). Cada módulo nuevo debe
 * agregar aquí sus rutas.
 */
class CompanyIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_switch_to_a_company_they_do_not_belong_to()
    {
        $user = $this->companyUser();
        $other = Company::factory()->create();

        $this->actingAs($user)
            ->post(route('companies.switch'), ['company_id' => $other->id])
            ->assertNotFound();
    }

    public function test_a_forged_session_company_is_ignored()
    {
        $user = $this->companyUser();
        $own = $user->default_company_id;
        $other = Company::factory()->create();

        $this->actingAs($user)
            ->withSession([EnsureCompanyContext::SESSION_KEY => $other->id])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('company.id', $own));
    }

    public function test_user_can_switch_between_their_companies()
    {
        $user = $this->companyUser();
        $second = Company::factory()->create();
        $second->users()->attach($user->id, ['is_active' => true]);

        $this->actingAs($user)
            ->post(route('companies.switch'), ['company_id' => $second->id])
            ->assertRedirect(route('dashboard'));

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('company.id', $second->id)
                ->has('companies', 2)
                // En la segunda empresa no tiene rol: sin permisos.
                ->where('auth.permissions', []));
    }

    public function test_roles_are_scoped_per_company()
    {
        $admin = $this->companyUser();
        $company = Company::query()->findOrFail($admin->default_company_id);

        // El mismo usuario es solo Vendedor en otra empresa.
        $other = Company::factory()->create();
        $other->users()->attach($admin->id, ['is_active' => true]);
        app(CompanyContext::class)
            ->run($other, fn () => $admin->assignRole(SystemRole::Seller->value));

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();

        $this->actingAs($admin)
            ->withSession([EnsureCompanyContext::SESSION_KEY => $other->id])
            ->get(route('admin.users.index'))
            ->assertForbidden();

        $this->assertNotSame($company->id, $other->id);
    }

    public function test_admin_cannot_manage_users_or_roles_of_another_company()
    {
        $admin = $this->companyUser();
        $foreignUser = $this->companyUser(SystemRole::Seller);
        $foreignCompany = Company::query()->findOrFail($foreignUser->default_company_id);
        $foreignRole = Role::query()->create([
            'name' => 'Rol ajeno',
            'guard_name' => 'web',
            'company_id' => $foreignCompany->id,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $foreignUser->id), [
                'name' => 'Hackeado',
                'roles' => [SystemRole::Administrator->value],
                'is_active' => true,
            ])
            ->assertNotFound();

        $this->actingAs($admin)
            ->put(route('admin.roles.update', $foreignRole->id), ['name' => 'Cambiado', 'permissions' => []])
            ->assertNotFound();

        $this->actingAs($admin)
            ->delete(route('admin.roles.destroy', $foreignRole->id))
            ->assertNotFound();

        $this->assertSame('Rol ajeno', $foreignRole->fresh()?->name);
        $this->assertNotSame('Hackeado', $foreignUser->fresh()?->name);
    }

    public function test_user_list_only_shows_members_of_the_active_company()
    {
        $admin = $this->companyUser();
        $foreign = $this->companyUser(SystemRole::Seller);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->has('users.data', 1)
                ->where('users.data.0.email', $admin->email)
                ->missing('users.data.1'));

        $this->assertNotSame($admin->default_company_id, $foreign->default_company_id);
    }
}
