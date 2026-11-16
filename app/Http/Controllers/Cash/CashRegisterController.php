<?php

namespace App\Http\Controllers\Cash;

use App\Domain\Cash\Models\CashRegister;
use App\Domain\Cash\Services\CashRegisterService;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Caja › Cajas físicas por sucursal. */
class CashRegisterController extends Controller
{
    public function __construct(private readonly CashRegisterService $registers) {}

    public function index(): Response
    {
        $registers = CashRegister::query()
            ->with(['establishment:id,name,cod_local', 'openSession.opener:id,name'])
            ->orderBy('name')
            ->get();

        return Inertia::render('cash/registers', [
            'registers' => $registers->map(fn (CashRegister $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'establishment_id' => $r->establishment_id,
                'establishment' => $r->establishment?->name,
                'is_active' => $r->is_active,
                'open_by' => $r->openSession?->opener?->name,
            ]),
            'establishments' => Establishment::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'cod_local'])
                ->map(fn (Establishment $e) => ['id' => $e->id, 'label' => "{$e->name} ({$e->cod_local})"]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $register = $this->registers->save($this->user($request), null, $this->validated($request, null));
        $this->toast("Caja {$register->name} creada.");

        return back();
    }

    public function update(Request $request, int $register): RedirectResponse
    {
        $model = CashRegister::query()->findOrFail($register);
        $this->registers->save($this->user($request), $model, $this->validated($request, $model));
        $this->toast("Caja {$model->name} actualizada.");

        return back();
    }

    public function destroy(Request $request, int $register): RedirectResponse
    {
        $model = CashRegister::query()->findOrFail($register);
        $this->registers->delete($this->user($request), $model);
        $this->toast("Caja {$model->name} eliminada.");

        return back();
    }

    /**
     * @return array{establishment_id: int, name: string, is_active: bool}
     */
    private function validated(Request $request, ?CashRegister $register): array
    {
        $companyId = app(CompanyContext::class)->id();

        $data = $request->validate([
            'establishment_id' => ['required', 'integer', Rule::exists('establishments', 'id')->where('company_id', $companyId)->where('is_active', true)],
            'name' => ['required', 'string', 'max:80', Rule::unique('cash_registers', 'name')->where('company_id', $companyId)->ignore($register?->id)],
            'is_active' => ['boolean'],
        ], [], ['establishment_id' => 'sucursal', 'name' => 'nombre']);

        return [
            'establishment_id' => (int) $data['establishment_id'],
            'name' => trim((string) $data['name']),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
