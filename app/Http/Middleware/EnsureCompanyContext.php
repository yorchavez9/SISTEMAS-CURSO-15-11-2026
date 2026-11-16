<?php

namespace App\Http\Middleware;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Company\Support\CompanyOnboarding;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resuelve la empresa activa de la sesión y verifica que el usuario tenga
 * acceso activo a ella. Sin empresa: onboarding (si está permitido) o la
 * pantalla «sin acceso».
 */
class EnsureCompanyContext
{
    public const SESSION_KEY = 'current_company_id';

    public function __construct(private readonly CompanyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();

        $company = $this->resolve($request, $user);

        if ($company === null) {
            return CompanyOnboarding::allowedFor($user)
                ? redirect()->route('companies.create')
                : redirect()->route('companies.no-access');
        }

        $request->session()->put(self::SESSION_KEY, $company->id);
        $this->context->set($company);

        // Spatie guarda en caché las relaciones del usuario; se limpian para
        // que los roles correspondan a la empresa activa.
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $next($request);
    }

    private function resolve(Request $request, User $user): ?Company
    {
        $accessible = CompanyContext::accessibleCompanies($user);

        foreach ([$request->session()->get(self::SESSION_KEY), $user->default_company_id] as $candidate) {
            if (is_int($candidate)) {
                $company = (clone $accessible)->find($candidate);

                if ($company !== null) {
                    return $company;
                }
            }
        }

        return $accessible->orderBy('companies.id')->first();
    }
}
