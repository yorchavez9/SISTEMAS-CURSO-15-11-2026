<?php

namespace App\Http\Controllers\Configuration;

use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Services\EstablishmentService;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Configuration\SaveEstablishmentRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Configuración › Sucursales y establecimientos. */
class EstablishmentController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly EstablishmentService $establishments,
    ) {}

    public function index(): Response
    {
        return Inertia::render('configuration/establishments', [
            'establishments' => Establishment::query()
                ->withCount('series')
                ->orderBy('cod_local')
                ->get()
                ->map(fn (Establishment $e) => [
                    'id' => $e->id,
                    'api_id' => $e->api_id,
                    'cod_local' => $e->cod_local,
                    'name' => $e->name,
                    'address' => $e->address,
                    'ubigeo' => $e->ubigeo,
                    'phone' => $e->phone,
                    'email' => $e->email,
                    'is_main' => $e->is_main,
                    'is_default' => $e->is_default,
                    'is_active' => $e->is_active,
                    'series_count' => (int) $e->getAttribute('series_count'),
                    'synced_at' => $e->synced_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(SaveEstablishmentRequest $request): RedirectResponse
    {
        $this->establishments->create($this->context->companyOrFail(), $this->user($request), $request->toData() + ['cod_local' => $request->codLocal()]);
        $this->toast('Sucursal registrada en la API y en el sistema.');

        return back();
    }

    public function update(SaveEstablishmentRequest $request, int $establishment): RedirectResponse
    {
        $this->establishments->update($this->context->companyOrFail(), $this->user($request), Establishment::query()->findOrFail($establishment), $request->toData());
        $this->toast('Sucursal actualizada.');

        return back();
    }

    public function destroy(Request $request, int $establishment): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->establishments->delete($this->context->companyOrFail(), $this->user($request), Establishment::query()->findOrFail($establishment));
        $this->toast('Sucursal eliminada.');

        return back();
    }

    public function makeDefault(Request $request, int $establishment): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->establishments->setDefault($this->context->companyOrFail(), $this->user($request), Establishment::query()->findOrFail($establishment));
        $this->toast('Sucursal predeterminada actualizada.');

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
