<?php

namespace App\Http\Controllers\Configuration;

use App\Domain\Company\Enums\SeriesType;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Services\DocumentSeriesService;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Configuration\StoreSeriesRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Configuración › Series de comprobantes. */
class DocumentSeriesController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly DocumentSeriesService $series,
    ) {}

    public function index(): Response
    {
        return Inertia::render('configuration/series', [
            'series' => DocumentSeries::query()
                ->with('establishment:id,cod_local,name')
                ->orderBy('establishment_id')
                ->orderBy('document_type')
                ->orderBy('series')
                ->get()
                ->map(fn (DocumentSeries $s) => [
                    'id' => $s->id,
                    'api_id' => $s->api_id,
                    'document_type' => $s->document_type->value,
                    'document_type_label' => $s->document_type->label(),
                    'sunat_code' => $s->document_type->sunatCode(),
                    'series' => $s->series,
                    'last_number' => $s->last_number,
                    'is_default' => $s->is_default,
                    'is_active' => $s->is_active,
                    'establishment' => $s->establishment === null ? null : [
                        'id' => $s->establishment->id,
                        'cod_local' => $s->establishment->cod_local,
                        'name' => $s->establishment->name,
                    ],
                ]),
            'establishments' => Establishment::query()->where('is_active', true)->orderBy('cod_local')
                ->get(['id', 'cod_local', 'name', 'api_id'])
                ->map(fn (Establishment $e) => ['id' => $e->id, 'label' => "{$e->cod_local} · {$e->name}", 'in_api' => $e->api_id !== null]),
            'types' => array_map(fn (SeriesType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
                'example' => $type->example(),
            ], SeriesType::inScope()),
        ]);
    }

    public function store(StoreSeriesRequest $request): RedirectResponse
    {
        $this->series->create(
            $this->context->companyOrFail(),
            $this->user($request),
            Establishment::query()->findOrFail($request->establishmentId()),
            $request->items(),
        );
        $this->toast('Series registradas en la API.');

        return back();
    }

    public function toggle(Request $request, int $series): RedirectResponse
    {
        $this->authorizeManage($request);
        $model = DocumentSeries::query()->findOrFail($series);
        $this->series->setActive($this->context->companyOrFail(), $this->user($request), $model, ! $model->is_active);
        $this->toast($model->is_active ? 'Serie activada.' : 'Serie desactivada.');

        return back();
    }

    public function makeDefault(Request $request, int $series): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->series->setDefault($this->user($request), DocumentSeries::query()->findOrFail($series));
        $this->toast('Serie predeterminada actualizada.');

        return back();
    }

    public function destroy(Request $request, int $series): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->series->delete($this->context->companyOrFail(), $this->user($request), DocumentSeries::query()->findOrFail($series));
        $this->toast('Serie eliminada.');

        return back();
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless($request->user()?->can('settings.company.manage'), 403);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
