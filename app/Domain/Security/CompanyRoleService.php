<?php

namespace App\Domain\Security;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles propios de una empresa. Los roles del sistema no se editan ni se
 * eliminan desde aquí (se mantienen con PermissionSeeder).
 */
class CompanyRoleService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly PermissionRegistrar $registrar,
    ) {}

    /**
     * @param  list<string>  $permissions
     */
    public function create(Company $company, string $name, array $permissions): Role
    {
        return DB::transaction(fn () => $this->context->run($company, function () use ($company, $name, $permissions): Role {
            $role = Role::query()->create([
                'name' => trim($name),
                'guard_name' => 'web',
                config('permission.column_names.team_foreign_key') => $company->id,
            ]);
            $role->syncPermissions($this->onlyCatalog($permissions));
            $this->registrar->forgetCachedPermissions();

            activity('roles')->performedOn($role)->event('created')
                ->withProperties(['permisos' => $role->permissions->pluck('name')->all()])
                ->log('Rol creado');

            return $role;
        }));
    }

    /**
     * @param  list<string>  $permissions
     */
    public function update(Company $company, Role $role, string $name, array $permissions): Role
    {
        $this->assertEditable($company, $role);

        return DB::transaction(fn () => $this->context->run($company, function () use ($role, $name, $permissions): Role {
            $before = $role->permissions->pluck('name')->all();
            $role->update(['name' => trim($name)]);
            $role->syncPermissions($this->onlyCatalog($permissions));
            $this->registrar->forgetCachedPermissions();

            activity('roles')->performedOn($role)->event('updated')
                ->withProperties([
                    'permisos_antes' => $before,
                    'permisos_despues' => $role->fresh()?->permissions->pluck('name')->all(),
                ])
                ->log('Rol actualizado');

            return $role;
        }));
    }

    public function delete(Company $company, Role $role): void
    {
        $this->assertEditable($company, $role);

        $assigned = DB::table('model_has_roles')->where('role_id', $role->id)->exists();

        if ($assigned) {
            throw ValidationException::withMessages([
                'role' => 'No se puede eliminar un rol asignado a usuarios. Quítalo primero de cada usuario.',
            ]);
        }

        DB::transaction(fn () => $this->context->run($company, function () use ($role): void {
            activity('roles')->performedOn($role)->event('deleted')
                ->withProperties(['nombre' => $role->name])
                ->log('Rol eliminado');

            $role->delete();
            $this->registrar->forgetCachedPermissions();
        }));
    }

    private function assertEditable(Company $company, Role $role): void
    {
        $teamKey = config('permission.column_names.team_foreign_key');

        if (CompanyRoles::isSystemRole($role)) {
            throw ValidationException::withMessages([
                'role' => 'Los roles del sistema no se pueden modificar.',
            ]);
        }

        // Defensa adicional: el controlador ya resuelve el rol con scope de empresa.
        abort_unless((int) $role->getAttribute($teamKey) === $company->id, 404);
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function onlyCatalog(array $permissions): array
    {
        return array_values(array_intersect($permissions, PermissionCatalog::all()));
    }
}
