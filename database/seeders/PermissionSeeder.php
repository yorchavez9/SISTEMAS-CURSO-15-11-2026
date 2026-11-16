<?php

namespace Database\Seeders;

use App\Domain\Security\PermissionCatalog;
use App\Domain\Security\SystemRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sincroniza el catálogo de permisos y los roles del sistema. Es
 * idempotente: se ejecuta en cada despliegue que agregue permisos.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $previousTeam = getPermissionsTeamId();
        // Roles del sistema: globales (company_id = null).
        setPermissionsTeamId(null);

        foreach (PermissionCatalog::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        Permission::query()
            ->where('guard_name', 'web')
            ->whereNotIn('name', PermissionCatalog::all())
            ->delete();

        foreach (SystemRole::cases() as $systemRole) {
            $role = Role::query()
                ->whereNull(config('permission.column_names.team_foreign_key'))
                ->where('name', $systemRole->value)
                ->where('guard_name', 'web')
                ->first()
                ?? Role::create(['name' => $systemRole->value, 'guard_name' => 'web']);

            $role->syncPermissions($systemRole->permissions());
        }

        setPermissionsTeamId($previousTeam);
        $registrar->forgetCachedPermissions();
    }
}
