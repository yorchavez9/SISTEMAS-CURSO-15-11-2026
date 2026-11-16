<?php

namespace App\Domain\Users\Actions;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\CompanyRoles;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Un administrador crea un usuario para su empresa. El correo queda
 * verificado porque lo da de alta un administrador de la empresa.
 */
class CreateCompanyUserAction
{
    public function __construct(private readonly CompanyContext $context) {}

    /**
     * @param  array{name: string, email: string, password: string, roles: list<string>, establishments?: list<int>}  $data
     */
    public function execute(Company $company, array $data): User
    {
        return DB::transaction(function () use ($company, $data): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
            ]);

            $user->forceFill([
                'email_verified_at' => now(),
                'default_company_id' => $company->id,
            ])->save();

            $company->users()->attach($user->id, ['is_active' => true]);

            $this->context->run($company, function () use ($company, $user, $data): void {
                $roles = CompanyRoles::available($company)->whereIn('name', $data['roles'])->get();
                $user->unsetRelation('roles');
                $user->syncRoles($roles);
                app(EstablishmentAccess::class)->assign($user, $data['establishments'] ?? []);

                activity('usuarios')
                    ->performedOn($user)
                    ->event('created')
                    ->withProperties(['email' => $user->email, 'roles' => $roles->pluck('name')->all()])
                    ->log('Usuario creado');
            });

            return $user;
        });
    }
}
