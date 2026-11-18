<?php

namespace App\Http\Controllers\Sales;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Services\ElectronicDocumentFactory;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Catalog\Models\PriceList;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Services\CustomerService;
use App\Domain\Inventory\Services\WarehouseService;
use App\Domain\Sales\Actions\ConfirmSaleAction;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentMethod;
use App\Domain\Sales\Services\PaymentMethodService;
use App\Http\Controllers\Controller;
use App\Http\Presenters\DocumentStatusPresenter;
use App\Http\Requests\Sales\StoreSaleRequest;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Punto de venta (pantalla 6). La venta se confirma en el backend y el POS
 * queda listo para la siguiente; el resultado llega como flash `sale`.
 */
class PosController extends Controller
{
    public function show(
        Request $request,
        CompanyContext $context,
        CashSessionService $cash,
        PaymentMethodService $methods,
        CustomerService $customers,
        EstablishmentAccess $access,
        WarehouseService $warehouses,
        Preferences $preferences,
    ): Response {
        $user = $this->user($request);
        $settings = $context->companyOrFail()->settingsOrDefault();
        $session = $cash->currentFor($user)?->load('register.establishment');
        $establishment = $session?->register->establishment ?? $access->defaultFor($user);
        $warehouse = $establishment instanceof Establishment ? $warehouses->ensureDefaultFor($establishment) : null;
        $finalConsumer = $customers->finalConsumer();

        return Inertia::render('sales/pos', [
            'settings' => [
                'igv_rate' => (string) $settings->igv_rate,
                'icbper_amount' => (string) $settings->icbper_amount,
                'boleta_threshold' => (string) $settings->boleta_identification_threshold,
                'tax_regime' => $settings->tax_regime,
                'currency' => $settings->default_currency,
                'ivap_rate' => $preferences->string('ivap_rate'),
                'default_document_kind' => $preferences->string('sales_default_document_kind'),
                'require_cash_session' => $preferences->boolean('sales_require_cash_session'),
                'allow_credit' => $preferences->boolean('sales_allow_credit'),
                'max_installments' => $preferences->integer('sales_max_installments'),
                'installment_interval_days' => $preferences->integer('sales_installment_interval_days'),
                'quick_cash_amounts' => $preferences->list('sales_quick_cash_amounts'),
                // Envío a SUNAT al cobrar: se propone el de la empresa.
                'send_mode_choice' => $preferences->boolean('billing_enabled') && $preferences->boolean('billing_pos_send_mode_choice'),
                'default_send_mode' => [
                    'factura' => ElectronicDocumentFactory::defaultSendMode(ElectronicDocumentType::Invoice, $settings),
                    'boleta' => ElectronicDocumentFactory::defaultSendMode(ElectronicDocumentType::Receipt, $settings),
                ],
            ],
            // Comprobantes habilitados por la empresa; el Nuevo RUS nunca emite facturas.
            'documentKinds' => array_values(array_filter(
                DocumentKind::options(),
                fn (array $o) => in_array($o['value'], $preferences->list('sales_enabled_document_kinds'), true)
                    && ! ($o['value'] === DocumentKind::Invoice->value && $settings->tax_regime === 'rus'),
            )),
            'paymentMethods' => array_values($methods->active()->map(fn (PaymentMethod $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'kind' => $m->kind->value,
                'gives_change' => $m->givesChange(),
                'requires_reference' => $m->requires_reference,
            ])->all()),
            'priceLists' => array_values(PriceList::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (PriceList $l) => ['id' => $l->id, 'name' => $l->name])->all()),
            'finalConsumer' => [
                'id' => $finalConsumer->id,
                'name' => $finalConsumer->name,
                'document_type' => $finalConsumer->document_type->value,
                'document_label' => $finalConsumer->document_type->shortLabel(),
                'document_number' => $finalConsumer->document_number,
                'price_list_id' => null,
                'is_final_consumer' => true,
            ],
            'session' => $session === null ? null : [
                'id' => $session->id,
                'code' => $session->code(),
                'register' => $session->register?->name,
            ],
            'establishment' => $establishment === null ? null : ['id' => $establishment->id, 'name' => $establishment->name],
            'warehouse' => $warehouse === null ? null : ['id' => $warehouse->id, 'name' => $warehouse->name],
            'can' => [
                'override_price' => $user->can('sales.discount.override'),
                'open_cash' => $user->can('cash.open'),
                'manage_customers' => $user->can('customers.manage'),
            ],
        ]);
    }

    public function store(StoreSaleRequest $request, ConfirmSaleAction $confirm): RedirectResponse
    {
        $sale = $confirm->execute($this->user($request), $request->toData());

        $change = $sale->payments()->where('status', 'confirmado')->get()
            ->reduce(fn (BigDecimal $c, Payment $p) => $c->plus($p->change_amount ?? '0'), BigDecimal::zero()->toScale(2));

        Inertia::flash('sale', [
            'id' => $sale->id,
            'code' => $sale->code(),
            'document_kind' => $sale->document_kind->label(),
            'total' => $sale->total,
            'paid' => $sale->paid_amount,
            'balance' => $sale->balance,
            'change' => (string) $change,
            'idempotency_key' => $sale->idempotency_key,
            // Con la emisión en tiempo real, aquí ya está emitido (y casi
            // siempre aceptado): la vista previa muestra el PDF al instante.
            'document' => ($document = $sale->electronicDocument()->first()) !== null
                ? DocumentStatusPresenter::make($document)
                : null,
        ]);

        return to_route('sales.pos');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
