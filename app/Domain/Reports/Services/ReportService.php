<?php

namespace App\Domain\Reports\Services;

use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Reports\Fiscal\FiscalReportCatalog;
use App\Domain\Reports\Fiscal\FiscalReportService;
use App\Domain\Reports\Jobs\GenerateReportJob;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Reports\ReportRegistry;
use App\Domain\Reports\Reports\Report;
use App\Domain\Reports\Support\ReportParameters;
use App\Models\User;
use App\Support\Dates;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Normaliza filtros (incluida la sucursal según permisos), arma la vista
 * previa y encola las exportaciones.
 */
class ReportService
{
    public const FORMATS = ['xlsx' => 'Excel', 'pdf' => 'PDF'];

    public function __construct(
        private readonly EstablishmentAccess $access,
        private readonly Preferences $preferences,
    ) {}

    /**
     * Sucursales que el usuario puede consultar.
     *
     * @return Collection<int, Establishment>
     */
    public function establishments(User $user): Collection
    {
        return $user->can('reports.view.all_branches')
            ? Establishment::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : $this->access->query($user)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function parameters(Report $report, User $user, array $input): ReportParameters
    {
        $from = $to = null;
        if ($report->usesDates()) {
            $to = $this->date($input['hasta'] ?? null) ?? CarbonImmutable::today();
            $from = $this->date($input['desde'] ?? null) ?? $to->startOfMonth();
            if ($from->greaterThan($to)) {
                [$from, $to] = [$to, $from];
            }
            $maxDays = $this->preferences->integer('reports_max_range_days');
            if ($maxDays > 0 && $from->diffInDays($to) + 1 > $maxDays) {
                throw ValidationException::withMessages(['desde' => "El rango no puede superar {$maxDays} días (Preferencias › Reportes)."]);
            }
        }

        $establishments = $this->establishments($user);
        $requested = is_numeric($input['sucursal'] ?? null) ? (int) $input['sucursal'] : null;
        $establishmentId = $requested !== null && $establishments->contains('id', $requested) ? $requested : null;
        if ($establishmentId === null && ! $user->can('reports.view.all_branches')) {
            // Sin permiso para «todas»: su sucursal por defecto (o ninguna, si no tiene).
            $establishmentId = $this->access->defaultFor($user)->id ?? -1;
        }

        $values = [];
        foreach ($report->filters() as $filter) {
            $raw = $input[$filter['key']] ?? null;
            $value = is_scalar($raw) ? trim((string) $raw) : '';

            $values[$filter['key']] = match ($filter['type']) {
                'select' => array_key_exists($value, $filter['options'] ?? []) ? $value : '',
                'checkbox' => in_array($value, ['1', 'true', 'on'], true) ? '1' : '',
                'text' => mb_substr($value, 0, 60),
                default => null,
            };
        }

        return new ReportParameters($from, $to, $establishmentId, array_filter($values, fn ($v) => $v !== null && $v !== ''));
    }

    /**
     * Primeras filas para la pantalla. Los totales solo se muestran si caben
     * todas las filas (si no, se exporta).
     *
     * @return array{rows: list<array<string, string|int|float|null>>, truncated: bool, totals: array<string, string>|null, limit: int}
     */
    public function preview(Report $report, ReportParameters $parameters): array
    {
        $limit = max(10, $this->preferences->integer('reports_preview_rows'));
        $rows = [];
        $truncated = false;

        foreach ($report->rows($parameters) as $row) {
            if (count($rows) === $limit) {
                $truncated = true;
                break;
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'truncated' => $truncated, 'totals' => $truncated ? null : self::totals($report->columns($parameters), $rows), 'limit' => $limit];
    }

    public function export(Report $report, ReportParameters $parameters, string $format, User $user): ReportExport
    {
        if (! array_key_exists($format, self::FORMATS)) {
            throw ValidationException::withMessages(['format' => 'Formato no disponible.']);
        }

        $export = ReportExport::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'report' => $report->key(),
            'format' => $format,
            'parameters' => $parameters->toArray(),
            'status' => ReportExport::PENDING,
        ]);

        GenerateReportJob::dispatch($export->id, $export->company_id);

        return $export;
    }

    /**
     * Exportaciones del usuario para las pantallas. `$report` acota a uno;
     * con prefijo `api:` y `$prefix = true`, a todos los de la API.
     *
     * @return list<array<string, mixed>>
     */
    public function exportList(User $user, ?string $report = null, bool $prefix = false): array
    {
        $titles = [];
        foreach (app(ReportRegistry::class)->all() as $r) {
            $titles[$r->key()] = $r->title();
        }
        foreach (FiscalReportCatalog::all() as $key => $definition) {
            $titles[FiscalReportService::EXPORT_PREFIX.$key] = $definition['title'].' (API)';
        }

        return array_values(ReportExport::query()
            ->where('user_id', $user->id)
            ->when($report !== null, fn ($q) => $prefix ? $q->where('report', 'like', $report.'%') : $q->where('report', $report))
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (ReportExport $e) => [
                'uuid' => $e->uuid,
                'report' => $titles[$e->report] ?? $e->report,
                'format' => $e->format,
                'status' => $e->status,
                'rows' => $e->rows,
                'size' => $e->size,
                'error' => $e->error,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->all());
    }

    /**
     * @param  list<array{key: string, label: string, type: string, total?: bool}>  $columns
     * @param  iterable<array<string, string|int|float|null>>  $rows
     * @return array<string, string>
     */
    public static function totals(array $columns, iterable $rows): array
    {
        $keys = array_column(array_filter($columns, fn (array $c) => ($c['total'] ?? false) === true), 'type', 'key');
        $sums = array_map(fn () => BigDecimal::zero(), $keys);

        foreach ($rows as $row) {
            foreach ($keys as $key => $type) {
                if (is_numeric($row[$key] ?? null)) {
                    $sums[$key] = $sums[$key]->plus((string) $row[$key]);
                }
            }
        }

        return array_map(fn (BigDecimal $sum) => (string) $sum, $sums);
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return Dates::strict($value);
    }
}
