<?php

namespace App\Http\Controllers\Company;

use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureCompanyContext;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CompanySwitchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $request->validate(['company_id' => ['required', 'integer']]);

        /** @var User $user */
        $user = $request->user();

        // 404 (no 403) para no revelar si la empresa existe.
        $company = CompanyContext::accessibleCompanies($user)->findOrFail($request->integer('company_id'));

        $request->session()->put(EnsureCompanyContext::SESSION_KEY, $company->id);
        $user->forceFill(['default_company_id' => $company->id])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Ahora trabajas en {$company->displayName()}."]);

        // Al panel: la página anterior puede mostrar datos de la otra empresa.
        return redirect()->route('dashboard');
    }
}
