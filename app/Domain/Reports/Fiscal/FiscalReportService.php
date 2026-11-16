<?php

namespace App\Domain\Reports\Fiscal;

use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Reports\Jobs\GenerateReportJob;
use App\Domain\Reports\Models\ReportExport;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Consulta los reportes fiscales de la API y encola sus archivos. Valida
 * los parámetros contra lo que documenta la colección antes de llamar.
 */
class FiscalReportService
{
    public const EXPORT_PREFIX = 'api:';

    public function __construct(
        private readonly SunatApiClientFactory $factory,
        private readonly CompanyContext $context,
        private readonly Preferences $preferences,
    ) {}

    /**
     * Valores admitidos para `documentos` del ZIP (preferencia; la colección
     * solo muestra `facturas`).
     *
     * @return array<string, string>
     */
    public function zipDocuments(): array
    {
        $values = array_values(array_filter(array_map('trim', explode(',', $this->preferences->string('reports_zip_documents')))));

        return array_combine($values, array_map(fn (string $v) => Str::headline($v), $values));
    }

    /**
     * Parámetros de consulta para la API, validados.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string|list<string>>
     */
    public function query(string $key, array $input): array
    {
        $definition = FiscalReportCatalog::find($key) ?? throw ValidationException::withMessages(['reporte' => 'Reporte no disponible.']);
        $extra = $definition['extra'];

        $rules = [
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ];
        if (in_array('tipos', $extra, true)) {
            $rules['tipos'] = ['nullable', 'array'];
            $rules['tipos.*'] = [Rule::in(array_keys(FiscalReportCatalog::TYPES))];
            $rules['estado_sunat'] = ['nullable', Rule::in(array_keys(FiscalReportCatalog::SUNAT_STATUSES))];
        }
        if (in_array('client_num_doc', $extra, true)) {
            $rules['cliente'] = ['required', 'regex:/^(\d{8}|\d{11})$/'];
        }
        if (in_array('documentos', $extra, true) && $this->zipDocuments() !== []) {
            $rules['documentos'] = ['nullable', Rule::in(array_keys($this->zipDocuments()))];
        }

        $data = Validator::make($input, $rules, ['cliente.regex' => 'Ingresa un DNI (8 dígitos) o RUC (11 dígitos).'], [
            'desde' => 'fecha inicial', 'hasta' => 'fecha final', 'cliente' => 'documento del cliente', 'estado_sunat' => 'estado SUNAT',
        ])->validate();

        $from = CarbonImmutable::parse((string) $data['desde']);
        $to = CarbonImmutable::parse((string) $data['hasta']);
        $maxDays = $this->preferences->integer('reports_max_range_days');
        if ($maxDays > 0 && $from->diffInDays($to) + 1 > $maxDays) {
            throw ValidationException::withMessages(['desde' => "El rango no puede superar {$maxDays} días (Preferencias › Reportes)."]);
        }

        $query = ['fecha_desde' => $from->toDateString(), 'fecha_hasta' => $to->toDateString()];
        if (! empty($data['tipos']) && is_array($data['tipos'])) {
            $query['tipos'] = array_values(array_unique(array_map('strval', $data['tipos'])));
        }
        if (! empty($data['estado_sunat'])) {
            $query['estado_sunat'] = (string) $data['estado_sunat'];
        }
        if (! empty($data['cliente'])) {
            $query['client_num_doc'] = (string) $data['cliente'];
        }
        if (! empty($data['documentos'])) {
            $query['documentos'] = (string) $data['documentos'];
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{data: mixed, meta: array<string, mixed>, message: string}
     */
    public function consult(string $key, array $input): array
    {
        $definition = FiscalReportCatalog::find($key);
        if ($definition === null || ! $definition['json']) {
            throw ValidationException::withMessages(['reporte' => 'Este reporte solo se descarga como archivo.']);
        }

        $query = $this->query($key, $input);
        // `formato=json` solo está documentado para el Registro de Ventas.
        if ($definition['files'] !== []) {
            $query['formato'] = 'json';
        }

        try {
            return $this->factory->fiscalReportsFor($this->context->companyOrFail())->json($definition['path'], $query);
        } catch (SunatApiException $e) {
            throw ValidationException::withMessages(['reporte' => 'La API no entregó el reporte: '.$e->getMessage()]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function export(string $key, string $format, array $input, User $user): ReportExport
    {
        $definition = FiscalReportCatalog::find($key);
        if ($definition === null || ! array_key_exists($format, $definition['files'])) {
            throw ValidationException::withMessages(['format' => 'Formato no disponible para este reporte.']);
        }

        $query = $this->query($key, $input);
        if ($key !== 'exportar-zip') {
            $query['formato'] = $format;
        }

        $export = ReportExport::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'report' => self::EXPORT_PREFIX.$key,
            'format' => $definition['files'][$format],
            'parameters' => ['api_query' => $query],
            'status' => ReportExport::PENDING,
        ]);

        GenerateReportJob::dispatch($export->id, $export->company_id);

        return $export;
    }

    /**
     * Descarga el archivo de la API para una exportación (lo llama la cola).
     *
     * @return array{mime: string|null, size: int}
     */
    public function download(ReportExport $export, string $target): array
    {
        $key = substr($export->report, strlen(self::EXPORT_PREFIX));
        $definition = FiscalReportCatalog::find($key) ?? throw new \RuntimeException('Reporte fiscal desconocido.');
        $query = is_array($export->parameters['api_query'] ?? null) ? $export->parameters['api_query'] : [];

        return $this->factory->fiscalReportsFor($this->context->companyOrFail())->file($definition['path'], $query, $target);
    }
}
