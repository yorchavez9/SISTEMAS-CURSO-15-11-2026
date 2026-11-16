<?php

namespace App\Http\Controllers;

use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Reports\Services\DashboardQueryService;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Models\User;
use App\Support\Dates;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel (pantalla 2). Sin `dashboard.view` muestra solo la bienvenida. La
 * sucursal es libre con `reports.view.all_branches`; sin ese permiso, la
 * del usuario.
 */
class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        DashboardQueryService $queries,
        EstablishmentAccess $access,
        Preferences $preferences,
        CompanyContext $context,
        SunatApiClientFactory $factory,
    ): Response {
        /** @var User $user */
        $user = $request->user();

        if (! $user->can('dashboard.view')) {
            return Inertia::render('dashboard', ['dashboard' => null]);
        }

        $allBranches = $user->can('reports.view.all_branches');
        $establishments = $allBranches
            ? Establishment::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : $access->query($user)->orderBy('name')->get(['id', 'name']);

        $requested = $request->filled('sucursal') ? $request->integer('sucursal') : null;
        $establishmentId = match (true) {
            $allBranches => $requested !== null && $establishments->contains('id', $requested) ? $requested : null,
            default => $requested !== null && $establishments->contains('id', $requested) ? $requested : $access->defaultFor($user)?->id,
        };

        $to = $this->date($request->string('hasta')->toString()) ?? CarbonImmutable::today();
        $from = $this->date($request->string('desde')->toString()) ?? $to->startOfMonth();
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return Inertia::render('dashboard', [
            'dashboard' => $queries->data($establishmentId, $from, $to),
            'filters' => [
                'sucursal' => $establishmentId,
                'desde' => $from->toDateString(),
                'hasta' => $to->toDateString(),
                'all_branches' => $allBranches,
            ],
            'establishments' => $establishments->map(fn (Establishment $e) => ['id' => $e->id, 'label' => $e->name])->values(),
            'fiscal' => Inertia::defer(fn () => $preferences->boolean('dashboard_show_fiscal_status') ? $this->fiscal($context, $factory) : null),
        ]);
    }

    /**
     * Estado de SUNAT según la API (GET /sunat/estado, #199) con caché de 5 min.
     *
     * @return array{ok: bool, data: array<string, mixed>|null, message: string|null}
     */
    private function fiscal(CompanyContext $context, SunatApiClientFactory $factory): array
    {
        $company = $context->companyOrFail();

        if (! $company->integration()->exists()) {
            return ['ok' => false, 'data' => null, 'message' => 'Sin integración con la API configurada.'];
        }

        return Cache::remember("dashboard:fiscal:{$company->id}", 300, function () use ($factory, $company): array {
            try {
                $data = $factory->configurationFor($company)->sunatStatus();

                return ['ok' => true, 'data' => array_intersect_key($data, array_flip(['disponible', 'circuit', 'fallas', 'entorno', 'mensaje'])), 'message' => null];
            } catch (SunatApiException $e) {
                return ['ok' => false, 'data' => null, 'message' => $e->getMessage()];
            }
        });
    }

    private function date(string $value): ?CarbonImmutable
    {
        return Dates::strict($value);
    }
}
