<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Company\Support\CompanyContext;
use App\Domain\Reports\Fiscal\FiscalReportCatalog;
use App\Domain\Reports\Fiscal\FiscalReportService;
use App\Domain\Reports\Services\ReportService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reportes fiscales que genera la API (#205, #217–#225): consulta en
 * pantalla (JSON mostrado tal cual) y archivos descargados por la cola.
 */
class FiscalReportController extends Controller
{
    public function __construct(
        private readonly FiscalReportService $fiscal,
        private readonly ReportService $reports,
    ) {}

    public function index(Request $request, CompanyContext $context): Response
    {
        $user = $this->user($request);
        abort_unless($user->can('billing.view'), 403);

        $key = $request->string('reporte')->toString();
        $definition = FiscalReportCatalog::find($key);
        $input = [
            'desde' => $request->string('desde')->toString() ?: CarbonImmutable::today()->startOfMonth()->toDateString(),
            'hasta' => $request->string('hasta')->toString() ?: CarbonImmutable::today()->toDateString(),
            'tipos' => array_values(array_filter((array) $request->query('tipos', []), 'is_string')),
            'estado_sunat' => $request->string('estado_sunat')->toString(),
            'cliente' => $request->string('cliente')->toString(),
            'documentos' => $request->string('documentos')->toString(),
        ];

        // Consulta solo cuando el usuario la pide (no en cada carga).
        $result = null;
        $error = null;
        if ($definition !== null && $definition['json'] && $request->boolean('consultar')) {
            try {
                $result = $this->fiscal->consult($key, $input);
            } catch (ValidationException $e) {
                $error = collect($e->errors())->flatten()->first();
            }
        }

        return Inertia::render('reports/fiscal', [
            'catalog' => collect(FiscalReportCatalog::all())->map(fn (array $d, string $k) => [
                'key' => $k,
                'title' => $d['title'],
                'description' => $d['description'],
                'files' => array_keys($d['files']),
                'json' => $d['json'],
                'extra' => $d['extra'],
            ])->values(),
            'selected' => $definition !== null ? $key : null,
            'input' => $input,
            'types' => FiscalReportCatalog::TYPES,
            'sunatStatuses' => FiscalReportCatalog::SUNAT_STATUSES,
            'zipDocuments' => $this->fiscal->zipDocuments(),
            'hasIntegration' => $context->companyOrFail()->integration()->exists(),
            'result' => $result,
            'error' => $error,
            'canExport' => $user->can('reports.export'),
            'exports' => $this->reports->exportList($user, FiscalReportService::EXPORT_PREFIX, true),
        ]);
    }

    public function export(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->can('billing.view') && $user->can('reports.export'), 403);

        $this->fiscal->export($request->string('reporte')->toString(), $request->string('format')->toString(), $request->except(['reporte', 'format']), $user);
        $this->toast('Pedido enviado a la API. El archivo aparecerá listo para descargar en unos momentos.');

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
