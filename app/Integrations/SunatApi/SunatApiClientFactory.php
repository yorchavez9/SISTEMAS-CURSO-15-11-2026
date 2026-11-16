<?php

namespace App\Integrations\SunatApi;

use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Models\Company;
use App\Integrations\SunatApi\Exceptions\SunatApiException;

/**
 * Crea clientes con las credenciales vigentes de cada empresa. Se lee la
 * integración en el momento de usarla (no al encolar), así una rotación de
 * credenciales no deja trabajos con credenciales viejas.
 */
class SunatApiClientFactory
{
    public function forCompany(Company $company): SunatApiClient
    {
        $integration = ApiIntegration::withoutGlobalScope('company')
            ->where('company_id', $company->id)
            ->first()
            ?? throw new SunatApiException(
                'La empresa no tiene configurada la integración con la API SUNAT.',
                errorCode: 'sin_integracion',
            );

        return $this->forCredentials($integration->credentials());
    }

    public function forCredentials(SunatApiCredentials $credentials): SunatApiClient
    {
        return new SunatApiClient($credentials);
    }

    public function configurationFor(Company $company): ConfigurationApi
    {
        return new ConfigurationApi($this->forCompany($company));
    }

    public function lookupFor(Company $company): LookupApi
    {
        return new LookupApi($this->forCompany($company));
    }

    public function billingFor(Company $company): BillingApi
    {
        return new BillingApi($this->forCompany($company));
    }

    public function batchesFor(Company $company): BatchApi
    {
        return new BatchApi($this->forCompany($company));
    }

    public function fiscalReportsFor(Company $company): FiscalReportsApi
    {
        return new FiscalReportsApi($this->forCompany($company));
    }

    public function verificationFor(Company $company): VerificationApi
    {
        return new VerificationApi($this->forCompany($company));
    }
}
