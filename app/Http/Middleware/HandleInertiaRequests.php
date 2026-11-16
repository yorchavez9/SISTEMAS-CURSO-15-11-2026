<?php

namespace App\Http\Middleware;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\PermissionCatalog;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Props compartidas. Regla de seguridad (docs/analisis/11 §1): solo
     * listas blancas de campos; nunca modelos completos ni datos de la
     * integración API. Las closures se evalúan al renderizar, después de
     * que EnsureCompanyContext fijó la empresa activa.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => fn () => $this->user($request->user()),
                'permissions' => fn () => $this->permissions($request->user()),
            ],
            'company' => fn () => $this->company(app(CompanyContext::class)->company()),
            'companies' => fn () => $request->user() === null
                ? []
                : CompanyContext::accessibleCompanies($request->user())
                    ->orderBy('business_name')
                    ->get(['companies.id', 'ruc', 'business_name', 'trade_name'])
                    ->map(fn (Company $company) => $this->company($company))
                    ->all(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function user(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
            'created_at' => $user->created_at?->toIso8601String(),
            'updated_at' => $user->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<string>
     */
    private function permissions(?User $user): array
    {
        if ($user === null || ! app(CompanyContext::class)->has()) {
            return [];
        }

        // El Administrador recibe el catálogo completo (coherente con Gate::before).
        return array_values(array_filter(
            PermissionCatalog::all(),
            fn (string $permission) => $user->can($permission),
        ));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function company(?Company $company): ?array
    {
        if ($company === null) {
            return null;
        }

        return [
            'id' => $company->id,
            'ruc' => $company->ruc,
            'name' => $company->displayName(),
            'business_name' => $company->business_name,
        ];
    }
}
