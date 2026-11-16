<?php

namespace App\Domain\Company\Actions;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Services\CustomerService;
use App\Domain\Security\SystemRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Crea una empresa y deja a su creador como Administrador. Los datos
 * fiscales completos se sincronizan luego desde la API (Fase 4).
 */
class CreateCompanyAction
{
    public function __construct(private readonly CompanyContext $context) {}

    /**
     * @param  array{ruc: string, business_name: string, trade_name?: string|null}  $data
     */
    public function execute(User $owner, array $data): Company
    {
        return DB::transaction(function () use ($owner, $data): Company {
            $company = Company::create([
                'ruc' => $data['ruc'],
                'business_name' => mb_strtoupper(trim($data['business_name'])),
                'trade_name' => filled($data['trade_name'] ?? null) ? trim($data['trade_name']) : null,
                'status' => 'activa',
            ]);

            $company->users()->attach($owner->id, ['is_active' => true]);

            if ($owner->default_company_id === null) {
                $owner->forceFill(['default_company_id' => $company->id])->save();
            }

            $this->context->run($company, function () use ($owner, $company): void {
                $owner->unsetRelation('roles');
                $owner->assignRole(SystemRole::Administrator->value);

                // Cliente genérico para boletas sin identificar (#87).
                app(CustomerService::class)->finalConsumer();

                activity('empresa')
                    ->performedOn($company)
                    ->causedBy($owner)
                    ->event('created')
                    ->withProperties(['ruc' => $company->ruc])
                    ->log('Empresa creada');
            });

            return $company;
        });
    }
}
