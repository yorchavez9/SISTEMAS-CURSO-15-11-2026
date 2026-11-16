<?php

namespace App\Http\Controllers\Company;

use App\Domain\Company\Actions\CreateCompanyAction;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Company\Support\CompanyOnboarding;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureCompanyContext;
use App\Http\Requests\Company\StoreCompanyRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyOnboardingController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (CompanyContext::accessibleCompanies($user)->exists()) {
            return redirect()->route('dashboard');
        }

        abort_unless(CompanyOnboarding::allowedFor($user), 403);

        return Inertia::render('company/onboarding');
    }

    public function store(StoreCompanyRequest $request, CreateCompanyAction $createCompany): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(CompanyOnboarding::allowedFor($user), 403);

        $company = $createCompany->execute($user, $request->toData());

        $request->session()->put(EnsureCompanyContext::SESSION_KEY, $company->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Empresa creada. Ahora configura la integración con la API SUNAT.']);

        return redirect()->route('dashboard');
    }

    public function noAccess(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (CompanyContext::accessibleCompanies($user)->exists()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('company/no-access');
    }
}
