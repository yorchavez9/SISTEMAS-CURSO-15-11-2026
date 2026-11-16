<?php

namespace App\Domain\Company\Services;

use App\Domain\Cash\Services\CashRegisterService;
use App\Domain\Company\Enums\SeriesType;
use App\Domain\Company\Models\ApiSyncChange;
use App\Domain\Company\Models\ApiSyncLog;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Services\WarehouseService;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\Mapping\RemoteBranch;
use App\Integrations\SunatApi\Mapping\RemoteCompany;
use App\Integrations\SunatApi\Mapping\RemoteSeries;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sincronización con diferencias y confirmación (docs/analisis/05 §9).
 *
 * 1. preview(): consulta la API, compara con MySQL y guarda las
 *    diferencias como borrador (nada cambia todavía).
 * 2. apply(): aplica solo las diferencias que el usuario seleccionó, en
 *    una transacción y en orden empresa → sucursales → series.
 */
class ConfigurationSyncService
{
    public const SCOPES = ['todo', 'empresa', 'sucursales', 'series'];

    private const COMPANY_FIELDS = [
        'ruc' => 'RUC',
        'business_name' => 'Razón social',
        'trade_name' => 'Nombre comercial',
        'fiscal_address' => 'Dirección fiscal',
        'ubigeo' => 'Ubigeo',
        'department' => 'Departamento',
        'province' => 'Provincia',
        'district' => 'Distrito',
        'phones' => 'Teléfonos',
        'emails' => 'Correos',
    ];

    private const SETTINGS_FIELDS = [
        'tax_regime' => 'Régimen tributario',
        'nrus_category' => 'Categoría Nuevo RUS',
        'igv_rate' => 'Tasa de IGV vigente',
        'sunat_environment' => 'Entorno SUNAT',
    ];

    private const BRANCH_FIELDS = [
        'name' => 'Nombre',
        'address' => 'Dirección',
        'ubigeo' => 'Ubigeo',
        'is_main' => 'Principal',
        'phone' => 'Teléfono',
        'email' => 'Correo',
        'is_active' => 'Activa',
    ];

    public function __construct(
        private readonly SunatApiClientFactory $factory,
        private readonly CompanyContext $context,
        private readonly WarehouseService $warehouses,
        private readonly CashRegisterService $registers,
    ) {}

    public function preview(Company $company, User $user, string $scope): ApiSyncLog
    {
        $api = $this->factory->configurationFor($company);

        try {
            $remoteCompany = in_array($scope, ['todo', 'empresa'], true) ? $api->company() : null;
            $remoteBranches = in_array($scope, ['todo', 'sucursales', 'series'], true) ? $api->branches() : [];
            $remoteSeries = in_array($scope, ['todo', 'series'], true) ? $api->series() : [];
        } catch (SunatApiException $e) {
            throw ValidationException::withMessages(['scope' => $e->getMessage()]);
        }

        // El RUC de la API reemplaza al local, salvo que ya sea otra empresa
        // de este sistema (no puede haber dos empresas con el mismo RUC).
        if ($remoteCompany?->ruc !== null && self::rucTakenByAnother($company, $remoteCompany->ruc)) {
            throw ValidationException::withMessages([
                'scope' => "El RUC {$remoteCompany->ruc} de estas credenciales ya está registrado como otra empresa en este sistema. Cámbiate a esa empresa para usarlas.",
            ]);
        }

        return $this->context->run($company, function () use ($company, $user, $scope, $remoteCompany, $remoteBranches, $remoteSeries): ApiSyncLog {
            return DB::transaction(function () use ($company, $user, $scope, $remoteCompany, $remoteBranches, $remoteSeries): ApiSyncLog {
                $changes = [
                    ...($remoteCompany ? $this->companyChanges($company, $remoteCompany) : []),
                    ...(in_array($scope, ['todo', 'sucursales'], true) ? $this->branchChanges($remoteBranches) : []),
                    ...(in_array($scope, ['todo', 'series'], true) ? $this->seriesChanges($remoteSeries, $remoteBranches) : []),
                ];

                $log = ApiSyncLog::create([
                    'scope' => $scope,
                    'triggered_by' => $user->id,
                    'status' => $changes === [] ? 'sin_cambios' : 'borrador',
                    'summary' => $this->summary($changes),
                ]);

                foreach ($changes as $change) {
                    $log->items()->create($change);
                }

                if ($changes === []) {
                    $company->forceFill(['api_synced_at' => now()])->save();
                }

                return $log;
            });
        });
    }

    /**
     * @param  list<int>  $changeIds
     */
    public function apply(ApiSyncLog $log, array $changeIds, User $user): ApiSyncLog
    {
        if ($log->status !== 'borrador') {
            throw ValidationException::withMessages(['changes' => 'Esta sincronización ya fue procesada.']);
        }

        $company = $this->context->companyOrFail();

        return DB::transaction(function () use ($log, $changeIds, $user, $company): ApiSyncLog {
            $order = ['company' => 0, 'establishment' => 1, 'series' => 2];
            $changes = $log->items()->lockForUpdate()->get()
                ->sortBy(fn (ApiSyncChange $change) => $order[$change->entity] ?? 9);
            $applied = 0;

            foreach ($changes as $change) {
                if (! in_array($change->id, $changeIds, true)) {
                    $change->update(['status' => 'omitido']);

                    continue;
                }

                $result = match ($change->entity) {
                    'company' => $this->applyCompany($company, $change),
                    'establishment' => $this->applyBranch($change),
                    'series' => $this->applySeries($change),
                    default => null,
                };

                // Una serie sin sucursal conocida no detiene el resto.
                if ($result === false) {
                    $change->update(['status' => 'omitido']);

                    continue;
                }

                $change->update(['status' => 'aplicado']);
                $applied++;
            }

            $this->ensureDefaults($company);
            $company->forceFill(['api_synced_at' => now()])->save();
            $log->update(['status' => 'aplicado', 'applied_at' => now()]);

            activity('configuracion')->performedOn($log)->causedBy($user)->event('applied')
                ->withProperties(['aplicados' => $applied, 'omitidos' => $changes->count() - $applied, 'alcance' => $log->scope])
                ->log('Sincronización con la API aplicada');

            return $log;
        });
    }

    /**
     * Trae todo de la API (empresa, sucursales y series) y lo aplica sin
     * revisión: lo usa el guardado de credenciales, porque los datos de la
     * cuenta de la API son los que valen.
     */
    public function syncAll(Company $company, User $user): ApiSyncLog
    {
        $log = $this->preview($company, $user, 'todo');

        if ($log->status !== 'borrador') {
            return $log;
        }

        return $this->context->run($company, fn () => $this->apply(
            $log,
            array_values(array_map('intval', $log->items()->pluck('id')->all())),
            $user,
        ));
    }

    public static function rucTakenByAnother(Company $company, string $ruc): bool
    {
        return $ruc !== $company->ruc && Company::query()->where('ruc', $ruc)->whereKeyNot($company->id)->exists();
    }

    public function discard(ApiSyncLog $log): void
    {
        if ($log->status === 'borrador') {
            $log->update(['status' => 'descartado']);
            $log->items()->update(['status' => 'omitido']);
        }
    }

    /**
     * Garantiza una sucursal predeterminada y una serie predeterminada por
     * sucursal y tipo, si hay candidatas.
     */
    public function ensureDefaults(Company $company): void
    {
        $default = $company->default_establishment_id !== null
            ? Establishment::query()->whereKey($company->default_establishment_id)->where('is_active', true)->first()
            : null;

        if ($default === null) {
            $default = Establishment::query()->where('is_active', true)
                ->orderByDesc('is_main')->orderBy('cod_local')->first();

            Establishment::query()->update(['is_default' => false]);

            if ($default !== null) {
                $default->update(['is_default' => true]);
            }

            $company->forceFill(['default_establishment_id' => $default?->id])->save();
        }

        // Cada sucursal activa necesita su almacén predeterminado (Fase 6) y una caja (Fase 7).
        Establishment::query()->where('is_active', true)->get()
            ->each(function (Establishment $establishment): void {
                $this->warehouses->ensureDefaultFor($establishment);
                $this->registers->ensureDefaultFor($establishment);
            });

        $groups = DocumentSeries::query()->where('is_active', true)->get()
            ->groupBy(fn (DocumentSeries $series) => $series->establishment_id.'|'.$series->document_type->value);

        foreach ($groups as $group) {
            if ($group->doesntContain('is_default', true)) {
                $group->sortBy('series')->first()?->update(['is_default' => true]);
            }
        }
    }

    // --- Diferencias -------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    private function companyChanges(Company $company, RemoteCompany $remote): array
    {
        $settings = $company->settingsOrDefault();
        $local = [];
        $incoming = [];

        $remoteValues = [
            // Las credenciales mandan: el RUC de la cuenta de la API reemplaza al local.
            'ruc' => $remote->ruc,
            'business_name' => $remote->businessName,
            'trade_name' => $remote->tradeName,
            'fiscal_address' => $remote->fiscalAddress,
            'ubigeo' => $remote->ubigeo,
            'department' => $remote->department,
            'province' => $remote->province,
            'district' => $remote->district,
            'phones' => $remote->phones === [] ? null : $remote->phones,
            'emails' => $remote->emails === [] ? null : $remote->emails,
            'tax_regime' => $remote->taxRegime,
            'nrus_category' => $remote->nrusCategory,
            'igv_rate' => $remote->igvRate,
            'sunat_environment' => $remote->environment,
        ];

        foreach ($remoteValues as $field => $value) {
            if ($value === null) {
                continue; // La API no informó el campo: no se toca.
            }

            $current = array_key_exists($field, self::SETTINGS_FIELDS)
                ? $settings->getAttribute($field)
                : $company->getAttribute($field);

            if ($field === 'igv_rate' && $current !== null) {
                $current = number_format((float) $current, 2, '.', '');
            }

            if ($this->normalize($current) !== $this->normalize($value)) {
                $local[$field] = $current;
                $incoming[$field] = $value;
            }
        }

        if ($incoming === []) {
            return [];
        }

        return [[
            'entity' => 'company',
            'entity_key' => $company->ruc,
            'label' => 'Datos de la empresa',
            'action' => 'actualizar',
            'local_values' => $local,
            'remote_values' => $incoming,
        ]];
    }

    /**
     * @param  list<RemoteBranch>  $remote
     * @return list<array<string, mixed>>
     */
    private function branchChanges(array $remote): array
    {
        $locals = Establishment::query()->get();
        $changes = [];
        $seen = [];

        foreach ($remote as $branch) {
            $local = $locals->first(fn (Establishment $e) => $branch->apiId !== null && $e->api_id === $branch->apiId)
                ?? $locals->first(fn (Establishment $e) => $e->cod_local === $branch->codLocal);

            $values = [
                'api_id' => $branch->apiId,
                'cod_local' => $branch->codLocal,
                'name' => $branch->name,
                'address' => $branch->address,
                'ubigeo' => $branch->ubigeo,
                'is_main' => $branch->isMain,
                'phone' => $branch->phone,
                'email' => $branch->email,
                'is_active' => $branch->isActive,
            ];

            if ($local === null) {
                $changes[] = $this->change('establishment', $branch->codLocal, "Sucursal {$branch->codLocal} · {$branch->name}", 'importar', null, $values);

                continue;
            }

            $seen[] = $local->id;
            [$localDiff, $remoteDiff] = $this->diff($local->only(array_keys(self::BRANCH_FIELDS)), $values, array_keys(self::BRANCH_FIELDS));

            if ($remoteDiff !== [] || $local->api_id !== $branch->apiId) {
                $changes[] = $this->change(
                    'establishment',
                    $branch->codLocal,
                    "Sucursal {$branch->codLocal} · {$local->name}",
                    'actualizar',
                    $localDiff,
                    $remoteDiff + ['api_id' => $branch->apiId, 'cod_local' => $branch->codLocal],
                );
            }
        }

        foreach ($locals as $local) {
            if (! in_array($local->id, $seen, true) && $local->api_id !== null && $local->is_active) {
                $changes[] = $this->change(
                    'establishment',
                    $local->cod_local,
                    "Sucursal {$local->cod_local} · {$local->name}",
                    'desactivar',
                    ['is_active' => true],
                    ['is_active' => false, 'cod_local' => $local->cod_local],
                );
            }
        }

        return $changes;
    }

    /**
     * @param  list<RemoteSeries>  $remote
     * @param  list<RemoteBranch>  $branches
     * @return list<array<string, mixed>>
     */
    private function seriesChanges(array $remote, array $branches): array
    {
        $locals = DocumentSeries::query()->with('establishment')->get();
        $branchCodes = collect($branches)->filter(fn (RemoteBranch $b) => $b->apiId !== null)
            ->mapWithKeys(fn (RemoteBranch $b) => [$b->apiId => $b->codLocal]);
        $changes = [];
        $seen = [];

        foreach ($remote as $series) {
            $type = SeriesType::tryFrom($series->type);

            if ($type === null || $series->series === '') {
                continue; // Tipo desconocido para el sistema: se ignora.
            }

            $codLocal = ($series->branchApiId !== null ? $branchCodes->get($series->branchApiId) : null) ?? $series->branchCode;
            $local = $locals->first(fn (DocumentSeries $s) => $series->apiId !== null && $s->api_id === $series->apiId)
                ?? $locals->first(fn (DocumentSeries $s) => $s->document_type === $type && $s->series === $series->series);

            $values = [
                'api_id' => $series->apiId,
                'document_type' => $type->value,
                'series' => $series->series,
                'cod_local' => $codLocal,
                'last_number' => $series->lastNumber,
                'is_active' => $series->isActive,
            ];
            $label = "{$type->label()} {$series->series}";

            if ($local === null) {
                $changes[] = $this->change('series', "{$type->value}:{$series->series}", $label, 'importar', null, $values);

                continue;
            }

            $seen[] = $local->id;
            $localValues = [
                'cod_local' => $local->establishment?->cod_local,
                'last_number' => $local->last_number,
                'is_active' => $local->is_active,
            ];
            $remoteValues = [
                'cod_local' => $codLocal ?? $local->establishment?->cod_local,
                // El correlativo solo sube (docs/analisis/05 §4).
                'last_number' => max($local->last_number, $series->lastNumber),
                'is_active' => $series->isActive,
            ];
            [$localDiff, $remoteDiff] = $this->diff($localValues, $remoteValues, array_keys($localValues));

            if ($remoteDiff !== [] || $local->api_id !== $series->apiId) {
                $changes[] = $this->change('series', "{$type->value}:{$series->series}", $label, 'actualizar', $localDiff,
                    $remoteDiff + ['api_id' => $series->apiId, 'document_type' => $type->value, 'series' => $series->series]);
            }
        }

        foreach ($locals as $local) {
            if (! in_array($local->id, $seen, true) && $local->api_id !== null && $local->is_active) {
                $changes[] = $this->change('series', "{$local->document_type->value}:{$local->series}",
                    "{$local->document_type->label()} {$local->series}", 'desactivar',
                    ['is_active' => true],
                    ['is_active' => false, 'document_type' => $local->document_type->value, 'series' => $local->series]);
            }
        }

        return $changes;
    }

    // --- Aplicación --------------------------------------------------------

    private function applyCompany(Company $company, ApiSyncChange $change): void
    {
        $values = $change->remote_values ?? [];
        $company->fill(array_intersect_key($values, self::COMPANY_FIELDS))->save();

        $settings = array_intersect_key($values, self::SETTINGS_FIELDS);

        if ($settings !== []) {
            $company->settingsOrDefault()->update($settings);
        }
    }

    private function applyBranch(ApiSyncChange $change): void
    {
        $values = $change->remote_values ?? [];
        $local = Establishment::query()
            ->where(fn ($q) => $q->where('cod_local', $values['cod_local'] ?? '')
                ->when(isset($values['api_id']), fn ($q) => $q->orWhere('api_id', $values['api_id'])))
            ->first();

        $attributes = array_intersect_key($values, array_flip(['api_id', 'cod_local', 'name', 'address', 'ubigeo', 'is_main', 'phone', 'email', 'is_active']));
        $attributes['synced_at'] = now();

        if ($local === null) {
            Establishment::create($attributes);
        } else {
            $local->update($attributes);
        }
    }

    /**
     * @return bool false si la serie no se pudo ubicar en una sucursal (se omite)
     */
    private function applySeries(ApiSyncChange $change): bool
    {
        $values = $change->remote_values ?? [];
        $type = SeriesType::from((string) $values['document_type']);
        $local = DocumentSeries::query()->where('document_type', $type)->where('series', $values['series'])->first();

        $establishmentId = isset($values['cod_local'])
            ? Establishment::query()->where('cod_local', $values['cod_local'])->value('id')
            : $local?->establishment_id;

        if ($establishmentId === null) {
            return false;
        }

        $attributes = array_intersect_key($values, array_flip(['api_id', 'last_number', 'is_active'])) + [
            'establishment_id' => $establishmentId,
            'synced_at' => now(),
        ];

        if ($local === null) {
            DocumentSeries::create($attributes + ['document_type' => $type, 'series' => $values['series']]);

            return true;
        }

        if (isset($attributes['last_number'])) {
            $attributes['last_number'] = max($local->last_number, (int) $attributes['last_number']);
        }

        $local->update($attributes);

        return true;
    }

    // --- Utilidades ----------------------------------------------------------

    /**
     * @param  array<string, mixed>  $local
     * @param  array<string, mixed>  $remote
     * @param  list<string>  $fields
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function diff(array $local, array $remote, array $fields): array
    {
        $localDiff = [];
        $remoteDiff = [];

        foreach ($fields as $field) {
            if (! array_key_exists($field, $remote) || $remote[$field] === null && ($local[$field] ?? null) === null) {
                continue;
            }

            if ($this->normalize($local[$field] ?? null) !== $this->normalize($remote[$field])) {
                $localDiff[$field] = $local[$field] ?? null;
                $remoteDiff[$field] = $remote[$field];
            }
        }

        return [$localDiff, $remoteDiff];
    }

    private function normalize(mixed $value): string
    {
        if (is_array($value)) {
            return json_encode(array_values($value), JSON_UNESCAPED_UNICODE) ?: '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return mb_strtoupper(trim((string) $value));
    }

    /**
     * @param  array<string, mixed>|null  $local
     * @param  array<string, mixed>  $remote
     * @return array<string, mixed>
     */
    private function change(string $entity, string $key, string $label, string $action, ?array $local, array $remote): array
    {
        return [
            'entity' => $entity,
            'entity_key' => $key,
            'label' => $label,
            'action' => $action,
            'local_values' => $local,
            'remote_values' => $remote,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     * @return array<string, int>
     */
    private function summary(array $changes): array
    {
        $summary = ['importar' => 0, 'actualizar' => 0, 'desactivar' => 0];

        foreach ($changes as $change) {
            $summary[$change['action']]++;
        }

        return $summary;
    }
}
