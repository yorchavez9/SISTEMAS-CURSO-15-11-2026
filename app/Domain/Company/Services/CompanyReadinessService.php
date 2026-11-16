<?php

namespace App\Domain\Company\Services;

use App\Domain\Company\Enums\IntegrationStatus;
use App\Domain\Company\Enums\SeriesType;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Models\Certificate;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;

/**
 * Checklist "lista para facturar" (docs/analisis/05 §5). La emisión de
 * comprobantes (Fase 8) exige que todos los pasos estén completos.
 */
class CompanyReadinessService
{
    /**
     * @return list<array{key: string, label: string, done: bool, detail: string}>
     */
    public function steps(Company $company): array
    {
        $integration = ApiIntegration::query()->first();
        $settings = $company->settingsOrDefault();
        $default = $company->default_establishment_id !== null
            ? Establishment::query()->whereKey($company->default_establishment_id)->where('is_active', true)->first()
            : null;
        $types = $settings->tax_regime === 'rus' ? [SeriesType::Receipt] : [SeriesType::Invoice, SeriesType::Receipt];
        $hasSeries = $default !== null && DocumentSeries::query()
            ->where('establishment_id', $default->id)
            ->where('is_active', true)
            ->whereIn('document_type', $types)
            ->exists();

        return [
            [
                'key' => 'integration',
                'label' => 'Credenciales de la API validadas',
                'done' => $integration?->status === IntegrationStatus::Connected,
                'detail' => $integration === null ? 'Registra tu API KEY y API SECRET.' : $integration->status->label(),
            ],
            [
                'key' => 'company',
                'label' => 'Datos de la empresa sincronizados',
                'done' => $company->api_synced_at !== null && $company->fiscal_address !== null,
                'detail' => $company->api_synced_at !== null
                    ? 'Última sincronización: '.$company->api_synced_at->format('d/m/Y H:i')
                    : 'Sincroniza los datos fiscales desde la API.',
            ],
            [
                'key' => 'certificate',
                'label' => 'Certificado digital cargado',
                'done' => Certificate::query()->where('status', 'vigente')->exists(),
                'detail' => 'Se sube a la API; el sistema solo guarda la fecha y el nombre del archivo.',
            ],
            [
                'key' => 'establishment',
                'label' => 'Sucursal predeterminada activa',
                'done' => $default !== null,
                'detail' => $default !== null ? "{$default->cod_local} · {$default->name}" : 'Importa o crea una sucursal y márcala como predeterminada.',
            ],
            [
                'key' => 'series',
                'label' => $settings->tax_regime === 'rus' ? 'Serie de boleta activa' : 'Series de factura o boleta activas',
                'done' => $hasSeries,
                'detail' => 'En la sucursal predeterminada.',
            ],
        ];
    }

    public function isReady(Company $company): bool
    {
        return collect($this->steps($company))->every(fn (array $step) => $step['done']);
    }
}
