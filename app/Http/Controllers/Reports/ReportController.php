<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Company\Models\Establishment;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Reports\ReportRegistry;
use App\Domain\Reports\Reports\Report;
use App\Domain\Reports\Services\ReportService;
use App\Domain\Reports\Services\ReportWriter;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reportes locales (pantalla 15): índice, vista previa con filtros,
 * exportación en cola y descarga (solo de quien la pidió).
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly ReportRegistry $registry,
        private readonly ReportService $reports,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('reports/index', [
            'reports' => array_map(fn (Report $r) => [
                'key' => $r->key(),
                'title' => $r->title(),
                'description' => $r->description(),
                'group' => $r->group(),
            ], $this->registry->visibleTo($user)),
            'exports' => $this->exports($user),
        ]);
    }

    public function show(Request $request, string $report, ReportWriter $writer): Response
    {
        $user = $this->user($request);
        $model = $this->report($user, $report);
        $parameters = $this->reports->parameters($model, $user, $request->query());

        return Inertia::render('reports/show', [
            'report' => [
                'key' => $model->key(),
                'title' => $model->title(),
                'description' => $model->description(),
                'filters' => $model->filters(),
                'columns' => $model->columns($parameters),
            ],
            'parameters' => [
                'desde' => $parameters->from?->toDateString(),
                'hasta' => $parameters->to?->toDateString(),
                'sucursal' => $parameters->establishmentId !== null && $parameters->establishmentId > 0 ? $parameters->establishmentId : null,
                ...$parameters->values,
            ],
            'summary' => $writer->describe($model, $parameters),
            'establishments' => $this->reports->establishments($user)->map(fn (Establishment $e) => ['id' => $e->id, 'label' => $e->name])->values(),
            'allBranches' => $user->can('reports.view.all_branches'),
            'preview' => $this->reports->preview($model, $parameters),
            'formats' => ReportService::FORMATS,
            'canExport' => $user->can('reports.export'),
            'exports' => $this->exports($user, $model->key()),
        ]);
    }

    public function export(Request $request, string $report): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->can('reports.export'), 403);
        $model = $this->report($user, $report);

        $parameters = $this->reports->parameters($model, $user, $request->except('format'));
        $this->reports->export($model, $parameters, $request->string('format')->toString(), $user);
        $this->toast('Exportación en preparación. Aparecerá lista para descargar en unos momentos.');

        return back();
    }

    public function download(Request $request, string $export): StreamedResponse
    {
        $user = $this->user($request);
        $model = ReportExport::query()->where('uuid', $export)->where('user_id', $user->id)->firstOrFail();
        abort_unless($model->status === ReportExport::READY && $model->path !== null, 404);

        $disk = Storage::disk($model->disk ?? 'local');
        abort_unless($disk->exists($model->path), 404, 'El archivo ya no está disponible: genera la exportación otra vez.');

        $name = sprintf('%s-%s.%s', $model->report, $model->created_at?->format('Ymd-His') ?? 'reporte', $model->format);

        return $disk->download($model->path, $name);
    }

    private function report(User $user, string $key): Report
    {
        $report = $this->registry->find($key);
        abort_if($report === null, 404);
        abort_unless($this->registry->allows($user, $report), 403);

        return $report;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function exports(User $user, ?string $report = null): array
    {
        return $this->reports->exportList($user, $report);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
