<?php

namespace App\Domain\Security;

use App\Domain\Company\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Consultas de roles por empresa. Una empresa ve los roles del sistema
 * (company_id null) y los propios; nunca los de otra empresa.
 */
final class CompanyRoles
{
    /**
     * @return Builder<Role>
     */
    public static function available(Company $company): Builder
    {
        $teamKey = config('permission.column_names.team_foreign_key');

        return Role::query()
            ->where('guard_name', 'web')
            ->where(fn (Builder $query) => $query
                ->whereNull($teamKey)
                ->orWhere($teamKey, $company->id));
    }

    /**
     * Administradores con acceso activo, opcionalmente excluyendo a un usuario.
     */
    public static function activeAdministratorCount(Company $company, ?int $exceptUserId = null): int
    {
        $teamKey = config('permission.column_names.team_foreign_key');
        $adminRoleId = Role::query()
            ->whereNull($teamKey)
            ->where('name', SystemRole::Administrator->value)
            ->value('id');

        return DB::table('model_has_roles')
            ->join('company_user', function ($join) use ($teamKey) {
                $join->on('company_user.user_id', '=', 'model_has_roles.model_id')
                    ->on('company_user.company_id', '=', "model_has_roles.{$teamKey}");
            })
            ->where('model_has_roles.role_id', $adminRoleId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->where("model_has_roles.{$teamKey}", $company->id)
            ->where('company_user.is_active', true)
            ->when($exceptUserId !== null, fn ($query) => $query->where('model_has_roles.model_id', '!=', $exceptUserId))
            ->count();
    }

    public static function isSystemRole(Role $role): bool
    {
        return $role->getAttribute(config('permission.column_names.team_foreign_key')) === null;
    }
}
