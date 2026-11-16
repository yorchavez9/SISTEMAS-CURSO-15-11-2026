<?php

namespace App\Http\Controllers\Configuration;

use App\Domain\Company\Models\ApiSyncChange;
use App\Domain\Company\Models\ApiSyncLog;
use App\Domain\Company\Services\ConfigurationSyncService;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuración › Sincronización: consultar la API, revisar diferencias y
 * aplicar solo lo confirmado (pasos 4–8 del flujo, docs/analisis/05 §5).
 */
class SyncController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ConfigurationSyncService $sync,
    ) {}

    public function index(Request $request): Response
    {
        $selected = $request->integer('log');
        $log = $selected > 0 ? ApiSyncLog::query()->with('items')->find($selected) : null;

        return Inertia::render('configuration/sync', [
            'logs' => ApiSyncLog::query()->with('user:id,name')->latest('id')->limit(15)->get()
                ->map(fn (ApiSyncLog $l) => [
                    'id' => $l->id,
                    'scope' => $l->scope,
                    'status' => $l->status,
                    'summary' => $l->summary ?? [],
                    'user' => $l->user?->name,
                    'created_at' => $l->created_at?->toIso8601String(),
                    'applied_at' => $l->applied_at?->toIso8601String(),
                ]),
            'selected' => $log === null ? null : [
                'id' => $log->id,
                'scope' => $log->scope,
                'status' => $log->status,
                'changes' => $log->items->map(fn (ApiSyncChange $c) => [
                    'id' => $c->id,
                    'entity' => $c->entity,
                    'label' => $c->label,
                    'action' => $c->action,
                    'local_values' => $c->local_values ?? [],
                    'remote_values' => $c->remote_values ?? [],
                    'status' => $c->status,
                ])->values(),
            ],
            'hasIntegration' => $this->context->companyOrFail()->integration()->exists(),
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);
        $request->validate(['scope' => ['required', Rule::in(ConfigurationSyncService::SCOPES)]]);

        $log = $this->sync->preview($this->context->companyOrFail(), $this->user($request), $request->string('scope')->toString());

        $this->toast($log->status === 'sin_cambios'
            ? 'No hay diferencias: los datos del sistema coinciden con la API.'
            : 'Revisa las diferencias y confirma las que quieras aplicar.', $log->status === 'sin_cambios' ? 'success' : 'info');

        return to_route('configuration.sync.index', ['log' => $log->id]);
    }

    public function apply(Request $request, int $log): RedirectResponse
    {
        $this->authorizeManage($request);
        $request->validate(['changes' => ['present', 'array'], 'changes.*' => ['integer']]);

        $model = ApiSyncLog::query()->findOrFail($log);
        $ids = array_values(array_map('intval', array_filter((array) $request->input('changes', []), 'is_numeric')));

        $this->sync->apply($model, $ids, $this->user($request));
        $this->toast(count($ids) === 0 ? 'Sincronización cerrada sin aplicar cambios.' : 'Cambios aplicados.');

        return to_route('configuration.sync.index', ['log' => $model->id]);
    }

    public function discard(Request $request, int $log): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->sync->discard(ApiSyncLog::query()->findOrFail($log));
        $this->toast('Sincronización descartada. No se cambió nada.', 'info');

        return to_route('configuration.sync.index');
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
