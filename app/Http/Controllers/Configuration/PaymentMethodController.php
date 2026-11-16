<?php

namespace App\Http\Controllers\Configuration;

use App\Domain\Sales\Enums\PaymentMethodKind;
use App\Domain\Sales\Models\PaymentMethod;
use App\Domain\Sales\Services\PaymentMethodService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Configuración › Medios de pago. */
class PaymentMethodController extends Controller
{
    public function __construct(private readonly PaymentMethodService $methods) {}

    public function index(Request $request): Response
    {
        $this->methods->ensureDefaults();

        return Inertia::render('configuration/payment-methods', [
            'methods' => array_values($this->methods->all()->map(fn (PaymentMethod $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'kind' => $m->kind->value,
                'kind_label' => $m->kind->label(),
                'affects_cash' => $m->affects_cash,
                'requires_reference' => $m->requires_reference,
                'is_active' => $m->is_active,
                'sort' => $m->sort,
                'in_use' => $this->methods->inUse($m),
            ])->all()),
            'kinds' => PaymentMethodKind::options(),
            'canEdit' => $request->user()?->can('settings.preferences') ?? false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $method = $this->methods->save($this->user($request), null, $this->methods->validate($request->all(), null));
        $this->toast("Medio de pago «{$method->name}» creado.");

        return back();
    }

    public function update(Request $request, int $method): RedirectResponse
    {
        $model = PaymentMethod::query()->findOrFail($method);
        $this->methods->save($this->user($request), $model, $this->methods->validate($request->all(), $model));
        $this->toast("Medio de pago «{$model->name}» actualizado.");

        return back();
    }

    public function destroy(Request $request, int $method): RedirectResponse
    {
        $model = PaymentMethod::query()->findOrFail($method);
        $this->methods->delete($this->user($request), $model);
        $this->toast("Medio de pago «{$model->name}» eliminado.");

        return back();
    }

    private function user(Request $request): User
    {
        abort_unless($request->user()?->can('settings.preferences'), 403);

        /** @var User */
        return $request->user();
    }
}
