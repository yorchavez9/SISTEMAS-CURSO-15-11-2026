<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Enums\TransferReason;
use App\Domain\Billing\Services\GuideService;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Sales\Models\Sale;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Facturación › Nueva guía de remisión remitente (desde una venta, una
 * transferencia o en blanco).
 */
class GuideController extends Controller
{
    public function __construct(
        private readonly GuideService $guides,
        private readonly Preferences $preferences,
    ) {}

    public function create(Request $request): Response
    {
        abort_unless($request->user()?->can('billing.guides'), 403);

        $sale = $request->filled('venta') ? Sale::query()->findOrFail($request->integer('venta')) : null;
        $transfer = $request->filled('transferencia') ? StockTransfer::query()->findOrFail($request->integer('transferencia')) : null;
        $enabled = $this->preferences->list('guide_transfer_reasons');

        return Inertia::render('billing/guide-create', [
            'initial' => $this->guides->prefill($sale, $transfer),
            'establishments' => Establishment::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'cod_local'])
                ->map(fn (Establishment $e) => ['id' => $e->id, 'label' => "{$e->name} ({$e->cod_local})"]),
            'reasons' => array_values(array_map(
                fn (TransferReason $r) => ['value' => $r->value, 'label' => $r->value.' · '.$r->label()],
                array_filter(TransferReason::cases(), fn (TransferReason $r) => in_array($r->value, $enabled, true)),
            )),
            'documentTypes' => IdentityDocumentType::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.guides'), 403);

        $source = match ($request->input('source.type')) {
            'venta' => Sale::query()->findOrFail((int) $request->input('source.id')),
            'transferencia' => StockTransfer::query()->findOrFail((int) $request->input('source.id')),
            default => null,
        };

        /** @var User $user */
        $user = $request->user();
        $document = $this->guides->create($user, $request->except(['source']), $source);
        $this->toast("Guía de remisión {$document->series} registrada; se emite en segundo plano.");

        return to_route('billing.show', $document->id);
    }
}
