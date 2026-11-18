<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Billing\Services\ElectronicDocumentFactory;
use App\Domain\Billing\Support\IssueDispatcher;
use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductPrice;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Services\EstablishmentAccess;
use App\Domain\Company\Services\SequenceService;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Inventory\Services\WarehouseService;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\DocumentStatus;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\PaymentMethod;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Support\CalculatedSale;
use App\Domain\Sales\Support\SaleCalculator;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Confirma una venta del POS en UNA transacción (docs/analisis/07 §8):
 * venta + ítems + cuotas + pagos + movimientos de caja + salida de stock.
 *
 * - El backend recalcula todo con SaleCalculator; lo enviado por el
 *   navegador son solo cantidades, precios y descuentos.
 * - `idempotency_key` (UNIQUE): un doble clic devuelve la misma venta.
 * - Cobro al contado o pago inicial exigen un turno de caja abierto.
 * - El comprobante electrónico queda «por emitir» (Fase 8).
 */
class ConfirmSaleAction
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly SaleCalculator $calculator,
        private readonly InventoryService $inventory,
        private readonly WarehouseService $warehouses,
        private readonly CashSessionService $cash,
        private readonly EstablishmentAccess $access,
        private readonly Preferences $preferences,
        private readonly ElectronicDocumentFactory $documents,
    ) {}

    /**
     * @param  array{
     *     idempotency_key: string,
     *     document_kind: DocumentKind,
     *     customer_id: int,
     *     payment_condition: PaymentCondition,
     *     price_list_id: int|null,
     *     global_discount: string,
     *     notes: string|null,
     *     items: list<array{product_id: int, quantity: string, unit_price: string|null, discount: string|null}>,
     *     payments: list<array{payment_method_id: int, amount: string, received_amount: string|null, reference: string|null}>,
     *     installments: list<array{due_date: string, amount: string}>,
     *     send_mode?: string|null,
     * }  $data
     */
    public function execute(User $user, array $data): Sale
    {
        $existing = Sale::query()->where('idempotency_key', $data['idempotency_key'])->first();

        if ($existing !== null) {
            return $existing;
        }

        $settings = $this->context->companyOrFail()->settingsOrDefault();

        if (! in_array($data['document_kind']->value, $this->preferences->list('sales_enabled_document_kinds'), true)) {
            throw ValidationException::withMessages(['document_kind' => "La empresa no tiene habilitada la emisión de {$data['document_kind']->label()} en el POS."]);
        }

        // Envío a SUNAT elegido al cobrar (si la empresa lo permite).
        $sendMode = $this->preferences->boolean('billing_pos_send_mode_choice') ? ($data['send_mode'] ?? null) : null;
        if ($sendMode === 'resumen' && $data['document_kind'] !== DocumentKind::Receipt) {
            throw ValidationException::withMessages(['send_mode' => 'El resumen diario solo aplica a boletas.']);
        }

        $customer = Customer::query()->where('is_active', true)->find($data['customer_id'])
            ?? throw ValidationException::withMessages(['customer_id' => 'El cliente no existe o está inactivo.']);

        $products = $this->loadProducts($data['items']);
        $lines = $this->resolveLines($user, $data, $products);

        try {
            $calc = $this->calculator->calculate(
                (string) $settings->igv_rate,
                (string) $settings->icbper_amount,
                $lines['calc'],
                $data['global_discount'],
                $this->preferences->string('ivap_rate'),
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        }

        $this->guardMinimumPrices($user, $calc, $lines['products']);
        $this->guardDocumentRules($data['document_kind'], $customer, $calc, (string) $settings->tax_regime, (string) $settings->boleta_identification_threshold);

        $total = BigDecimal::of($calc->total);
        $payments = $this->validatePayments($data['payments']);
        $paid = array_reduce($payments, fn (BigDecimal $c, array $p) => $c->plus($p['amount']), BigDecimal::zero()->toScale(2));
        $installments = $this->validateInstallments($data, $customer, $total, $paid);

        try {
            return DB::transaction(function () use ($user, $data, $customer, $calc, $lines, $payments, $paid, $installments, $total, $settings, $sendMode): Sale {
                $session = null;

                if ($payments !== []) {
                    $current = $this->cash->currentFor($user);

                    if ($current === null && $this->preferences->boolean('sales_require_cash_session')) {
                        throw ValidationException::withMessages(['payments' => 'Abre tu turno de caja para cobrar.']);
                    }

                    // Sin turno (si la empresa lo permite): el pago queda sin movimiento de caja.
                    $session = $current !== null ? CashSession::query()->sharedLock()->findOrFail($current->id) : null;

                    if ($session !== null && ! $session->isOpen()) {
                        throw ValidationException::withMessages(['payments' => 'Tu turno de caja se cerró. Abre uno nuevo para cobrar.']);
                    }
                }

                $establishment = $this->establishmentFor($user, $session);
                $warehouse = $this->warehouses->ensureDefaultFor($establishment);
                $balance = $total->minus($paid);

                $sale = Sale::create([
                    'uuid' => (string) Str::uuid(),
                    'establishment_id' => $establishment->id,
                    'warehouse_id' => $warehouse->id,
                    'cash_session_id' => $session?->id,
                    'customer_id' => $customer->id,
                    'user_id' => $user->id,
                    'price_list_id' => $data['price_list_id'],
                    'sale_number' => app(SequenceService::class)->next('venta', fn () => Sale::query()->max('sale_number')),
                    'document_kind' => $data['document_kind'],
                    'document_status' => $data['document_kind']->isElectronic() ? DocumentStatus::Pending : DocumentStatus::NotApplicable,
                    'currency' => $settings->default_currency,
                    'payment_condition' => $data['payment_condition'],
                    'igv_rate' => (string) $settings->igv_rate,
                    'op_gravadas' => $calc->opGravadas,
                    'op_exoneradas' => $calc->opExoneradas,
                    'op_inafectas' => $calc->opInafectas,
                    'op_exportacion' => $calc->opExportacion,
                    'global_discount' => $calc->globalDiscount,
                    'total_discount' => $calc->totalDiscount,
                    'igv' => $calc->igv,
                    'icbper' => $calc->icbper,
                    'total' => $calc->total,
                    'paid_amount' => (string) $paid,
                    'balance' => (string) $balance,
                    'status' => SaleStatus::Completed,
                    'payment_status' => $this->paymentStatus($total, $paid),
                    'issued_at' => now(),
                    'due_date' => $installments !== [] ? end($installments)['due_date'] : null,
                    'notes' => $data['notes'],
                    'idempotency_key' => $data['idempotency_key'],
                ]);

                $this->storeItems($sale, $calc, $lines['products']);

                foreach ($installments as $number => $installment) {
                    $sale->installments()->create(['number' => $number + 1, 'due_date' => $installment['due_date'], 'amount' => (string) $installment['amount']]);
                }

                foreach ($payments as $payment) {
                    $sale->payments()->create([
                        'payment_method_id' => $payment['method']->id,
                        'cash_session_id' => $session?->id,
                        'amount' => (string) $payment['amount'],
                        'received_amount' => $payment['received'] !== null ? (string) $payment['received'] : null,
                        'change_amount' => $payment['received'] !== null ? (string) $payment['received']->minus($payment['amount']) : null,
                        'reference' => $payment['reference'],
                        'paid_at' => now(),
                        'user_id' => $user->id,
                        'status' => 'confirmado',
                    ]);

                    if ($session !== null) {
                        $this->cash->record($session, CashMovementType::SaleIncome, $payment['method'], $payment['amount'], "Venta {$sale->code()}", $user, $sale);
                    }
                }

                $this->moveStock($sale, $warehouse, $calc, $lines['products'], $user);

                // Factura o boleta: el comprobante nace «por emitir» en la misma transacción.
                $document = $this->documents->fromSale($sale, $user, $sendMode);

                if ($document !== null && $this->preferences->boolean('billing_enabled')) {
                    IssueDispatcher::issue($document);
                }

                activity('ventas')->performedOn($sale)->causedBy($user)->event('created')
                    ->withProperties(['comprobante' => $sale->document_kind->value, 'total' => $sale->total, 'condicion' => $sale->payment_condition->value])
                    ->log("Venta {$sale->code()} registrada");

                return $sale;
            }, attempts: 3); // reintenta solo ante interbloqueos (errores de concurrencia)
        } catch (UniqueConstraintViolationException $e) {
            // Doble envío simultáneo con la misma clave: se devuelve la venta ya creada.
            return Sale::query()->where('idempotency_key', $data['idempotency_key'])->first() ?? throw $e;
        }
    }

    /**
     * @param  list<array{product_id: int, quantity: string, unit_price: string|null, discount: string|null}>  $items
     * @return Collection<int, Product>
     */
    private function loadProducts(array $items): Collection
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Agrega al menos un producto.']);
        }

        $products = Product::query()->with('unit:id,sunat_code')->where('is_active', true)
            ->whereIn('id', array_unique(array_column($items, 'product_id')))->get()->keyBy('id');

        foreach ($items as $index => $item) {
            if (! $products->has($item['product_id'])) {
                throw ValidationException::withMessages(["items.{$index}.product_id" => 'El producto no existe o está inactivo.']);
            }
        }

        return $products;
    }

    /**
     * Precio de cada línea: el enviado solo si el usuario puede cambiarlo;
     * si no, el de la lista de precios o el precio de venta.
     *
     * @param  array{price_list_id: int|null, items: list<array{product_id: int, quantity: string, unit_price: string|null, discount: string|null}>}  $data
     * @param  Collection<int, Product>  $products
     * @return array{calc: list<array{quantity: string, unit_price: string, discount: string, affectation: IgvAffectation, icbper: bool}>, products: list<Product>}
     */
    private function resolveLines(User $user, array $data, Collection $products): array
    {
        $listPrices = $data['price_list_id'] !== null
            ? ProductPrice::query()->where('price_list_id', $data['price_list_id'])->whereIn('product_id', $products->keys())->pluck('price', 'product_id')
            : collect();
        $canOverride = $user->can('sales.discount.override');

        $calc = [];
        $lineProducts = [];

        foreach ($data['items'] as $index => $item) {
            /** @var Product $product */
            $product = $products->get($item['product_id']);
            $listPrice = BigDecimal::of((string) ($listPrices->get($product->id) ?? $product->sale_price));
            $price = $listPrice;

            if ($item['unit_price'] !== null && ! BigDecimal::of($item['unit_price'])->isEqualTo($listPrice)) {
                if (! $canOverride) {
                    throw ValidationException::withMessages(["items.{$index}.unit_price" => "No tienes permiso para cambiar el precio de «{$product->name}»."]);
                }
                $price = BigDecimal::of($item['unit_price']);
            }

            $calc[] = [
                'quantity' => $item['quantity'],
                'unit_price' => (string) $price,
                'discount' => $item['discount'] ?? '0',
                'affectation' => $product->igv_affectation,
                'icbper' => $product->icbper_applies,
            ];
            $lineProducts[] = $product;
        }

        return ['calc' => $calc, 'products' => $lineProducts];
    }

    /**
     * El precio efectivo (con descuentos) no baja del precio mínimo salvo
     * con el permiso sales.discount.override.
     *
     * @param  list<Product>  $products
     */
    private function guardMinimumPrices(User $user, CalculatedSale $calc, array $products): void
    {
        if ($user->can('sales.discount.override')) {
            return;
        }

        foreach ($calc->lines as $index => $line) {
            $min = $products[$index]->min_price;

            if ($min === null) {
                continue;
            }

            $effective = BigDecimal::of($line->gross)->minus($line->discount)->dividedBy($line->quantity, 6, RoundingMode::HalfUp);

            if ($effective->isLessThan(BigDecimal::of($min)->toScale(2, RoundingMode::HalfUp))) {
                throw ValidationException::withMessages(["items.{$index}.discount" => "«{$products[$index]->name}» quedaría por debajo de su precio mínimo (S/ ".BigDecimal::of($min)->toScale(2, RoundingMode::HalfUp).').']);
            }
        }
    }

    private function guardDocumentRules(DocumentKind $kind, Customer $customer, CalculatedSale $calc, string $regime, string $threshold): void
    {
        if ($kind === DocumentKind::Invoice) {
            if ($regime === 'rus') {
                throw ValidationException::withMessages(['document_kind' => 'Las empresas del Nuevo RUS no emiten facturas.']);
            }

            if ($customer->document_type !== IdentityDocumentType::Ruc) {
                throw ValidationException::withMessages(['customer_id' => 'La factura requiere un cliente con RUC.']);
            }
        }

        if ($kind === DocumentKind::Receipt && $customer->isFinalConsumer()
            && BigDecimal::of($calc->total)->isGreaterThanOrEqualTo(BigDecimal::of($threshold))) {
            throw ValidationException::withMessages(['customer_id' => 'Las boletas desde S/ '.BigDecimal::of($threshold)->toScale(2).' deben identificar al cliente (DNI u otro documento).']);
        }
    }

    /**
     * @param  list<array{payment_method_id: int, amount: string, received_amount: string|null, reference: string|null}>  $payments
     * @return list<array{method: PaymentMethod, amount: BigDecimal, received: BigDecimal|null, reference: string|null}>
     */
    private function validatePayments(array $payments): array
    {
        $methods = PaymentMethod::query()->where('is_active', true)
            ->whereIn('id', array_column($payments, 'payment_method_id'))->get()->keyBy('id');
        $result = [];

        foreach ($payments as $index => $payment) {
            /** @var PaymentMethod|null $method */
            $method = $methods->get($payment['payment_method_id']);

            if ($method === null) {
                throw ValidationException::withMessages(["payments.{$index}.payment_method_id" => 'Medio de pago no válido.']);
            }

            $amount = BigDecimal::of($payment['amount'])->toScale(2, RoundingMode::HalfUp);

            if ($amount->isLessThanOrEqualTo(0)) {
                throw ValidationException::withMessages(["payments.{$index}.amount" => 'El monto debe ser mayor que cero.']);
            }

            $received = null;
            if ($method->givesChange()) {
                $received = $payment['received_amount'] !== null ? BigDecimal::of($payment['received_amount'])->toScale(2, RoundingMode::HalfUp) : $amount;

                if ($received->isLessThan($amount)) {
                    throw ValidationException::withMessages(["payments.{$index}.received_amount" => 'El monto recibido es menor que el importe.']);
                }
            }

            if ($method->requires_reference && blank($payment['reference'])) {
                throw ValidationException::withMessages(["payments.{$index}.reference" => "Indica la referencia de «{$method->name}» (n.º de operación)."]);
            }

            $result[] = ['method' => $method, 'amount' => $amount, 'received' => $received, 'reference' => $payment['reference']];
        }

        return $result;
    }

    /**
     * @param  array{payment_condition: PaymentCondition, installments: list<array{due_date: string, amount: string}>}  $data
     * @return list<array{due_date: Carbon, amount: BigDecimal}>
     */
    private function validateInstallments(array $data, Customer $customer, BigDecimal $total, BigDecimal $paid): array
    {
        if ($data['payment_condition'] === PaymentCondition::Cash) {
            if (! $paid->isEqualTo($total)) {
                throw ValidationException::withMessages(['payments' => 'Los pagos (S/ '.$paid.') deben cubrir el total de la venta (S/ '.$total->toScale(2).').']);
            }

            return [];
        }

        if (! $this->preferences->boolean('sales_allow_credit')) {
            throw ValidationException::withMessages(['payment_condition' => 'La empresa no tiene habilitadas las ventas al crédito.']);
        }

        if (count($data['installments']) > $this->preferences->integer('sales_max_installments')) {
            throw ValidationException::withMessages(['installments' => 'Se permiten como máximo '.$this->preferences->integer('sales_max_installments').' cuotas.']);
        }

        if ($customer->isFinalConsumer()) {
            throw ValidationException::withMessages(['customer_id' => 'Una venta al crédito requiere un cliente identificado.']);
        }

        if ($paid->isGreaterThanOrEqualTo($total)) {
            throw ValidationException::withMessages(['payments' => 'El pago inicial cubre todo el total: registra la venta al contado.']);
        }

        if ($data['installments'] === []) {
            throw ValidationException::withMessages(['installments' => 'Agrega al menos una cuota.']);
        }

        $result = [];
        $sum = BigDecimal::zero();
        $previous = Carbon::today();

        foreach ($data['installments'] as $index => $installment) {
            $due = Carbon::parse($installment['due_date'])->startOfDay();
            $amount = BigDecimal::of($installment['amount'])->toScale(2, RoundingMode::HalfUp);

            if ($due->lessThanOrEqualTo($previous)) {
                throw ValidationException::withMessages(["installments.{$index}.due_date" => 'Las fechas de las cuotas deben ser posteriores a hoy y estar en orden.']);
            }

            if ($amount->isLessThanOrEqualTo(0)) {
                throw ValidationException::withMessages(["installments.{$index}.amount" => 'El monto de la cuota debe ser mayor que cero.']);
            }

            $previous = $due;
            $sum = $sum->plus($amount);
            $result[] = ['due_date' => $due, 'amount' => $amount];
        }

        $balance = $total->minus($paid);

        if (! $sum->isEqualTo($balance)) {
            throw ValidationException::withMessages(['installments' => 'Las cuotas (S/ '.$sum->toScale(2).') deben sumar el saldo a crédito (S/ '.$balance->toScale(2).').']);
        }

        if ($customer->credit_limit !== null) {
            $outstanding = BigDecimal::of((string) (Sale::query()
                ->where('customer_id', $customer->id)
                ->where('status', SaleStatus::Completed)
                ->sum('balance') ?: '0'));

            if ($outstanding->plus($balance)->isGreaterThan(BigDecimal::of($customer->credit_limit))) {
                throw ValidationException::withMessages(['customer_id' => 'Supera la línea de crédito del cliente (S/ '.BigDecimal::of($customer->credit_limit)->toScale(2).'; deuda actual S/ '.$outstanding->toScale(2, RoundingMode::HalfUp).').']);
            }
        }

        return $result;
    }

    private function establishmentFor(User $user, ?CashSession $session): Establishment
    {
        if ($session !== null) {
            return Establishment::query()->findOrFail($session->register()->firstOrFail()->establishment_id);
        }

        return $this->access->defaultFor($user)
            ?? throw ValidationException::withMessages(['establishment' => 'No tienes una sucursal activa asignada.']);
    }

    /**
     * @param  list<Product>  $products
     */
    private function storeItems(Sale $sale, CalculatedSale $calc, array $products): void
    {
        foreach ($calc->lines as $index => $line) {
            $product = $products[$index];

            $sale->items()->create([
                'product_id' => $product->id,
                'line_number' => $index + 1,
                'code' => $product->code,
                'description' => $product->name,
                'unit_code' => $product->unit->sunat_code,
                'sunat_product_code' => $product->sunat_product_code,
                'igv_affectation' => $product->igv_affectation->value,
                'tracks_stock' => $product->tracks_stock,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'unit_value' => $line->unitValue,
                'discount_amount' => $line->discount,
                'base_amount' => $line->base,
                'igv_amount' => $line->igv,
                'icbper_amount' => $line->icbper,
                'total' => $line->total,
            ]);
        }
    }

    /**
     * @param  list<Product>  $products
     */
    private function moveStock(Sale $sale, Warehouse $warehouse, CalculatedSale $calc, array $products, User $user): void
    {
        $lines = [];

        foreach ($calc->lines as $index => $line) {
            if ($products[$index]->tracks_stock) {
                $lines[] = ['product' => $products[$index], 'quantity' => $line->quantity];
            }
        }

        if ($lines !== []) {
            $this->inventory->move($warehouse, MovementType::Sale, $lines, $sale, $user, "Venta {$sale->code()}");
        }
    }

    private function paymentStatus(BigDecimal $total, BigDecimal $paid): PaymentStatus
    {
        return match (true) {
            $paid->isGreaterThanOrEqualTo($total) => PaymentStatus::Paid,
            $paid->isPositive() => PaymentStatus::Partial,
            default => PaymentStatus::Pending,
        };
    }
}
