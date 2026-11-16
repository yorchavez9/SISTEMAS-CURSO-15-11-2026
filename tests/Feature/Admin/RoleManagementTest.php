<?php

namespace Tests\Feature\Admin;

use App\Domain\Company\Models\Company;
use App\Domain\Security\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_a_custom_role_for_their_company()
    {
        $admin = $this->companyUser();

        $this->actingAs($admin)
            ->post(route('admin.roles.store'), [
                'name' => 'Almacenero',
                'permissions' => ['inventory.view', 'inventory.adjust', 'no.existe'],
            ])
            ->assertSessionHasErrors('permissions.2');

        $this->actingAs($admin)
            ->post(route('admin.roles.store'), [
                'name' => 'Almacenero',
                'permissions' => ['inventory.view', 'inventory.adjust'],
            ])
            ->assertSessionHasNoErrors();

        $role = Role::query()->where('name', 'Almacenero')->firstOrFail();

        $this->assertSame($admin->default_company_id, $role->getAttribute('company_id'));
        $this->assertEqualsCanonicalizing(['inventory.view', 'inventory.adjust'], $role->permissions->pluck('name')->all());
    }

    public function test_system_role_names_are_reserved_and_system_roles_are_read_only()
    {
        $admin = $this->companyUser();
        $systemRole = Role::query()->where('name', SystemRole::Seller->value)->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.roles.store'), ['name' => 'Administrador', 'permissions' => []])
            ->assertSessionHasErrors('name');

        $this->actingAs($admin)
            ->put(route('admin.roles.update', $systemRole->id), ['name' => 'Vendedor Pro', 'permissions' => []])
            ->assertSessionHasErrors('role');

        $this->actingAs($admin)
            ->delete(route('admin.roles.destroy', $systemRole->id))
            ->assertSessionHasErrors('role');

        $this->assertSame(SystemRole::Seller->value, $systemRole->fresh()?->name);
    }

    public function test_assigned_roles_cannot_be_deleted()
    {
        $admin = $this->companyUser();
        $company = Company::query()->findOrFail($admin->default_company_id);

        $this->actingAs($admin)->post(route('admin.roles.store'), ['name' => 'Temporal', 'permissions' => []]);
        $role = Role::query()->where('name', 'Temporal')->firstOrFail();

        $this->actingAs($admin)->put(route('admin.users.update', $admin->id), [
            'name' => $admin->name,
            'roles' => [SystemRole::Administrator->value, 'Temporal'],
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->delete(route('admin.roles.destroy', $role->id))
            ->assertSessionHasErrors('role');

        $this->assertNotNull($role->fresh());
        $this->assertNotNull($company);
    }

    public function test_roles_page_lists_system_and_own_roles_only()
    {
        $admin = $this->companyUser();
        $other = Company::factory()->create();
        Role::query()->create(['name' => 'Ajeno', 'guard_name' => 'web', 'company_id' => $other->id]);

        $this->actingAs($admin)->post(route('admin.roles.store'), ['name' => 'Propio', 'permissions' => []]);

        $this->actingAs($admin)
            ->get(route('admin.roles.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/roles/index')
                ->has('roles', 5)
                ->where('roles.0.is_system', true)
                ->where('roles.4.name', 'Propio')
                ->has('catalog'));
    }

    public function test_supervisor_cannot_manage_roles()
    {
        $this->actingAs($this->companyUser(SystemRole::Supervisor))
            ->get(route('admin.roles.index'))
            ->assertForbidden();
    }
}
