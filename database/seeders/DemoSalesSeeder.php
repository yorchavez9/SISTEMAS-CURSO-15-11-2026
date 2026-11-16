<?php

namespace Database\Seeders;

use App\Domain\Cash\Models\CashRegister;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Services\CustomerService;
use App\Domain\Sales\Actions\ConfirmSaleAction;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Services\PaymentMethodService;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Ventas de demostración: el cajero demo abre su caja y registra una boleta
 * al contado, una factura con pago mixto y una venta al crédito. Idempotente.
 * Solo desarrollo.
 */
class DemoSalesSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSalesSeeder no se ejecuta en producción.');
        }

        $company = Company::query()->where('ruc', '20131312955')->first();
        $cashier = User::query()->where('email', 'cajero@demo.test')->first();

        if ($company === null || $cashier === null) {
            return;
        }

        app(CompanyContext::class)->run($company, function () use ($cashier): void {
            $methods = app(PaymentMethodService::class);
            $methods->ensureDefaults();

            if (Sale::query()->exists()) {
                return;
            }

            $register = CashRegister::query()->orderBy('id')->first();
            $products = Product::query()->whereIn('code', ['LAP-001', 'ACC-001', 'ACC-002', 'SRV-001'])->pluck('id', 'code');
            $ruc = Customer::query()->where('document_number', '20100070970')->first();

            if ($register === null || $products->count() < 4 || $ruc === null) {
                return;
            }

            auth()->setUser($cashier);
            $cash = app(CashSessionService::class);
            $cash->currentFor($cashier) ?? $cash->open($cashier, $register, '200.00', notes: 'Turno de demostración');

            $cashId = $methods->cash()->id;
            $yapeId = $methods->active()->firstWhere('name', 'Yape')->id ?? $cashId;
            $confirm = app(ConfirmSaleAction::class);
            $finalConsumer = app(CustomerService::class)->finalConsumer()->id;
            $id = fn (string $code): int => (int) $products->get($code);

            // Boleta al contado: mouse + 2 bolsas (ICBPER).
            $confirm->execute($cashier, $this->sale(DocumentKind::Receipt, $finalConsumer, PaymentCondition::Cash,
                [$this->item($id('ACC-001'), '1'), $this->item($id('ACC-002'), '2')],
                [$this->payment($cashId, '61.00', '100.00')],
            ));

            // Factura con pago mixto: servicio (efectivo + Yape).
            $confirm->execute($cashier, $this->sale(DocumentKind::Invoice, $ruc->id, PaymentCondition::Cash,
                [$this->item($id('SRV-001'), '1')],
                [$this->payment($cashId, '20.00'), $this->payment($yapeId, '100.00', reference: 'YP-0001')],
            ));

            // Venta al crédito en dos cuotas.
            $confirm->execute($cashier, $this->sale(DocumentKind::Invoice, $ruc->id, PaymentCondition::Credit,
                [$this->item($id('LAP-001'), '1')],
                [],
                [
                    ['due_date' => now()->addDays(30)->toDateString(), 'amount' => '1180.00'],
                    ['due_date' => now()->addDays(60)->toDateString(), 'amount' => '1180.00'],
                ],
            ));
        });
    }

    /**
     * @param  list<array{product_id: int, quantity: string, unit_price: string|null, discount: string|null}>  $items
     * @param  list<array{payment_method_id: int, amount: string, received_amount: string|null, reference: string|null}>  $payments
     * @param  list<array{due_date: string, amount: string}>  $installments
     * @return array{idempotency_key: string, document_kind: DocumentKind, customer_id: int, payment_condition: PaymentCondition, price_list_id: int|null, global_discount: string, notes: string|null, items: list<array{product_id: int, quantity: string, unit_price: string|null, discount: string|null}>, payments: list<array{payment_method_id: int, amount: string, received_amount: string|null, reference: string|null}>, installments: list<array{due_date: string, amount: string}>}
     */
    private function sale(DocumentKind $kind, int $customerId, PaymentCondition $condition, array $items, array $payments, array $installments = []): array
    {
        return [
            'idempotency_key' => (string) Str::uuid(),
            'document_kind' => $kind,
            'customer_id' => $customerId,
            'payment_condition' => $condition,
            'price_list_id' => null,
            'global_discount' => '0',
            'notes' => null,
            'items' => $items,
            'payments' => $payments,
            'installments' => $installments,
        ];
    }

    /**
     * @return array{product_id: int, quantity: string, unit_price: string|null, discount: string|null}
     */
    private function item(int $productId, string $quantity): array
    {
        return ['product_id' => $productId, 'quantity' => $quantity, 'unit_price' => null, 'discount' => null];
    }

    /**
     * @return array{payment_method_id: int, amount: string, received_amount: string|null, reference: string|null}
     */
    private function payment(int $methodId, string $amount, ?string $received = null, ?string $reference = null): array
    {
        return ['payment_method_id' => $methodId, 'amount' => $amount, 'received_amount' => $received, 'reference' => $reference];
    }
}
