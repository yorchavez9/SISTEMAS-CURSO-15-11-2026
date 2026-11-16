<?php

namespace App\Domain\Users\Actions;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\CompanyRoles;
use App\Domain\Security\SystemRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edita nombre, roles y acceso de un usuario dentro de una empresa.
 * Reglas: nadie se quita el acceso a sí mismo y la empresa conserva al
 * menos un Administrador activo.
 */
class UpdateCompanyUserAction
{
    public function __construct(private readonly CompanyContext $context) {}

    /**
     * @param  array{name: string, roles: list<string>, is_active: bool, establishments?: list<int>}  $data
     */
    public function execute(Company $company, User $actor, User $user, array $data): User
    {
        return DB::transaction(function () use ($company, $actor, $user, $data): User {
            if ($actor->is($user) && ! $data['is_active']) {
                throw ValidationException::withMessages([
                    'is_active' => 'No puedes quitarte el acceso a ti mismo.',
                ]);
            }

            $keepsAdmin = $data['is_active'] && in_array(SystemRole::Administrator->value, $data['roles'], true);

            if (! $keepsAdmin && CompanyRoles::activeAdministratorCount($company, $user->id) === 0) {
                throw ValidationException::withMessages([
                    'roles' => 'La empresa debe conservar al menos un Administrador activo.',
                ]);
            }

            $user->update(['name' => $data['name']]);
            $company->users()->updateExistingPivot($user->id, ['is_active' => $data['is_active']]);

            $this->context->run($company, function () use ($company, $user, $data): void {
                $before = $user->roles()->pluck('name')->all();
                $roles = CompanyRoles::available($company)->whereIn('name', $data['roles'])->get();
                $user->unsetRelation('roles');
                $user->syncRoles($roles);

                if (array_key_exists('establishments', $data)) {
                    app(EstablishmentAccess::class)->assign($user, $data['establishments']);
                }

                activity('usuarios')
                    ->performedOn($user)
                    ->event('updated')
                    ->withProperties([
                        'roles_antes' => $before,
                        'roles_despues' => $roles->pluck('name')->all(),
                        'activo' => $data['is_active'],
                    ])
                    ->log('Usuario actualizado');
            });

            return $user;
        });
    }
}
