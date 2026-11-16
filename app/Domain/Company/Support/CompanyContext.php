<?php

namespace App\Domain\Company\Support;

use App\Domain\Company\Exceptions\MissingCompanyContextException;
use App\Domain\Company\Models\Company;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Empresa activa de la petición o del job en curso (docs/analisis/05 §11).
 *
 * Se registra como servicio "scoped": hay una instancia por petición y por
 * job, así un job nunca hereda la empresa de otro.
 */
class CompanyContext
{
    private ?Company $company = null;

    public function __construct(private readonly PermissionRegistrar $permissions) {}

    public function set(?Company $company): void
    {
        $this->company = $company;
        $this->permissions->setPermissionsTeamId($company?->id);
    }

    public function company(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company?->id;
    }

    public function has(): bool
    {
        return $this->company !== null;
    }

    public function companyOrFail(): Company
    {
        return $this->company ?? throw new MissingCompanyContextException;
    }

    /**
     * Ejecuta un bloque con otra empresa activa y restaura la anterior.
     * Pensado para jobs y comandos, que reciben el company_id explícito.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Company $company, Closure $callback): mixed
    {
        $previous = $this->company;
        $this->set($company);

        try {
            return $callback();
        } finally {
            $this->set($previous);
        }
    }

    /**
     * Empresas a las que el usuario tiene acceso activo.
     *
     * @return Builder<Company>
     */
    public static function accessibleCompanies(User $user): Builder
    {
        return Company::query()
            ->where('status', 'activa')
            ->whereHas('users', fn (Builder $query) => $query
                ->whereKey($user->getKey())
                ->where('company_user.is_active', true));
    }
}
