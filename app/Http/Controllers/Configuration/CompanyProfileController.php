<?php

namespace App\Http\Controllers\Configuration;

use App\Domain\Company\Models\CompanySetting;
use App\Domain\Company\Services\CompanyProfileService;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Configuration\UpdateCompanyProfileRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Configuración › Datos de empresa y régimen tributario. */
class CompanyProfileController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function edit(): Response
    {
        $company = $this->context->companyOrFail();
        $settings = $company->settingsOrDefault();

        return Inertia::render('configuration/company', [
            'profile' => [
                'ruc' => $company->ruc,
                'business_name' => $company->business_name,
                'trade_name' => $company->trade_name,
                'fiscal_address' => $company->fiscal_address,
                'ubigeo' => $company->ubigeo,
                'department' => $company->department,
                'province' => $company->province,
                'district' => $company->district,
                'phones' => $company->phones ?? [],
                'emails' => $company->emails ?? [],
                'thanks_message' => $company->thanks_message,
                'api_synced_at' => $company->api_synced_at?->toIso8601String(),
            ],
            'settings' => [
                'tax_regime' => $settings->tax_regime,
                'tax_regime_label' => CompanySetting::regimeLabel($settings->tax_regime),
                'nrus_category' => $settings->nrus_category,
                'igv_rate' => $settings->igv_rate,
                'igv_rate_override' => $settings->igv_rate_override,
                'sunat_environment' => $settings->sunat_environment,
            ],
            'hasIntegration' => $company->integration()->exists(),
        ]);
    }

    public function update(UpdateCompanyProfileRequest $request, CompanyProfileService $profile): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $profile->update($this->context->companyOrFail(), $user, $request->toData());

        $this->toast('Datos de la empresa actualizados en la API y en el sistema.');

        return to_route('configuration.company.edit');
    }
}
