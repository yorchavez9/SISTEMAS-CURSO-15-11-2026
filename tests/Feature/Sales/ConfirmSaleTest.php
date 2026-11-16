<?php

namespace Tests\Feature\Sales;

use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Cash\Models\CashMovement;
use App\Domain\Catalog\Models\PriceList;
use App\Domain\Catalog\Models\ProductPrice;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\DocumentStatus;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Sale;
use App\Domain\Security\SystemRole;
use Illuminate\Validation\ValidationException;

class ConfirmSaleTest extends SalesTestCase
{
    public function test_cash_sale_creates_items_payment_cash_movement_and_stock_exit(): void
    {
        $product = $this->product('P-1');
        $this->withStock($product, '10');
        $session = $this->openSession();

        $sale = $this->confirm($this->saleData($product, '2', ['payments' => $this->cashPayment('20.00', '50')]));

        $this->assertSame('V-000001', $sale->code());
        $this->assertSame('20.00', $sale->total);
        $this->assertSame('16.95', $sale->op_gravadas);
        $this->assertSame('3.05', $sale->igv);
        $this->assertSame(PaymentStatus::Paid, $sale->payment_status);
        $this->assertSame(DocumentStatus::Pending, $sale->document_status);
        $this->assertSame($session->id, $sale->cash_session_id);
        $this->assertSame($this->main->id, $sale->warehouse_id);

        $this->inContext(function () use ($sale, $product) {
            $item = $sale->items()->firstOrFail();
            $this->assertSame('P-1', $item->code);
            $this->assertSame('NIU', $item->unit_code);
            $this->assertSame('2.0000', $item->quantity);

            $payment = $sale->payments()->firstOrFail();
            $this->assertSame('50.00', $payment->received_amount);
            $this->assertSame('30.00', $payment->change_amount);

            $movement = CashMovement::query()->where('source_id', $sale->id)->firstOrFail();
            $this->assertSame(CashMovementType::SaleIncome, $movement->type);
            $this->assertSame('20.00', $movement->amount);

            $stock = StockMovement::query()->where('type', MovementType::Sale)->where('product_id', $product->id)->firstOrFail();
            $this->assertSame('-2.0000', $stock->quantity);
            $this->assertSame($sale->id, $stock->source_id);
        });

        $this->assertSame('8.0000', $this->stock($this->main, $product)?->quantity);
        $this->assertKardexMatchesStock($this->main, $product);
    }

    public function test_same_idempotency_key_returns_the_same_sale(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();
        $data = $this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]);

        $first = $this->confirm($data);
        $second = $this->confirm($data);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, $this->inContext(fn () => Sale::query()->count()));
        $this->assertSame('9.0000', $this->stock($this->main, $product)?->quantity);
    }

    public function test_cannot_collect_without_an_open_cash_session(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');

        $this->expectExceptionMessage('Abre tu turno de caja para cobrar.');
        $this->confirm($this->saleData($product, '1', ['payments' => $this->cashPayment('10.00')]));
    }

    public function test_cash_sale_requires_payments_covering_the_total(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();

        $this->expectException(ValidationException::class);
        $this->confirm($this->saleData($product, '2', ['payments' => $this->cashPayment('15.00')]));
    }

    public function test_mixed_payment_and_reference_rules(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();
        $transfer = $this->methodNamed('Transferencia bancaria');

        try {
            $this->confirm($this->saleData($product, '2', ['payments' => [
                ['payment_method_id' => $transfer->id, 'amount' => '20.00', 'received_amount' => null, 'reference' => null],
            ]]));
            $this->fail('La transferencia sin referencia debió fallar.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payments.0.reference', $e->errors());
        }

        $sale = $this->confirm($this->saleData($product, '2', ['payments' => [
            ['payment_method_id' => $this->cashMethod()->id, 'amount' => '5.00', 'received_amount' => '10', 'reference' => null],
            ['payment_method_id' => $transfer->id, 'amount' => '15.00', 'received_amount' => '99', 'reference' => 'OP-123'],
        ]]));

        $this->inContext(function () use ($sale) {
            $payments = $sale->payments()->get();
            $this->assertCount(2, $payments);
            $this->assertNull($payments[1]->received_amount, 'Solo el efectivo registra monto recibido.');
            $this->assertSame('5.00', $payments[0]->change_amount);
        });
    }

    public function test_insufficient_stock_rolls_back_everything(): void
    {
        $product = $this->product();
        $this->withStock($product, '1');
        $this->openSession();

        try {
            $this->confirm($this->saleData($product, '2', ['payments' => $this->cashPayment('20.00')]));
            $this->fail('Debió fallar por stock.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Stock insuficiente', $e->getMessage());
        }

        $this->inContext(function () {
            $this->assertSame(0, Sale::query()->count());
            $this->assertSame(0, CashMovement::query()->count());
        });
        $this->assertSame('1.0000', $this->stock($this->main, $product)?->quantity);
    }

    public function test_services_do_not_move_stock(): void
    {
        $service = $this->product('SERV', tracksStock: false);
        $this->openSession();

        $sale = $this->confirm($this->saleData($service, '1', ['payments' => $this->cashPayment('10.00')]));

        $this->assertSame('10.00', $sale->total);
        $this->assertSame(0, $this->inContext(fn () => StockMovement::query()->count()));
    }

    public function test_invoice_requires_ruc_customer(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();

        try {
            $this->confirm($this->saleData($product, '1', ['document_kind' => DocumentKind::Invoice, 'customer_id' => $this->dniCustomer->id, 'payments' => $this->cashPayment('10.00')]));
            $this->fail('La factura a DNI debió fallar.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer_id', $e->errors());
        }

        $sale = $this->confirm($this->saleData($product, '1', ['document_kind' => DocumentKind::Invoice, 'customer_id' => $this->rucCustomer->id, 'payments' => $this->cashPayment('10.00')]));
        $this->assertSame(DocumentKind::Invoice, $sale->document_kind);
    }

    public function test_receipt_over_threshold_requires_identified_customer(): void
    {
        $product = $this->product();
        $this->withStock($product, '100');
        $this->openSession();

        try {
            $this->confirm($this->saleData($product, '70', ['payments' => $this->cashPayment('700.00')]));
            $this->fail('La boleta de 700 sin identificar debió fallar.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer_id', $e->errors());
        }

        $sale = $this->confirm($this->saleData($product, '70', ['customer_id' => $this->dniCustomer->id, 'payments' => $this->cashPayment('700.00')]));
        $this->assertSame('700.00', $sale->total);
    }

    public function test_sale_note_is_not_electronic(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();

        $sale = $this->confirm($this->saleData($product, '1', ['document_kind' => DocumentKind::SaleNote, 'payments' => $this->cashPayment('10.00')]));

        $this->assertSame(DocumentStatus::NotApplicable, $sale->document_status);
    }

    public function test_price_override_and_minimum_price_need_permission(): void
    {
        $product = $this->product();
        $this->inContext(fn () => $product->update(['min_price' => '9']));
        $this->withStock($product, '10');
        $seller = $this->companyUser(SystemRole::Seller, $this->company);
        $this->openSession($seller);

        try {
            $this->confirm($this->saleData($product, '1', ['items' => [['product_id' => $product->id, 'quantity' => '1', 'unit_price' => '5', 'discount' => null]], 'payments' => $this->cashPayment('5.00')]), $seller);
            $this->fail('El vendedor no puede cambiar el precio.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.unit_price', $e->errors());
        }

        try {
            $this->confirm($this->saleData($product, '1', ['items' => [['product_id' => $product->id, 'quantity' => '1', 'unit_price' => null, 'discount' => '2']], 'payments' => $this->cashPayment('8.00')]), $seller);
            $this->fail('El descuento bajo el mínimo debió fallar.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.discount', $e->errors());
        }

        // Descuento dentro del mínimo: permitido.
        $sale = $this->confirm($this->saleData($product, '1', ['items' => [['product_id' => $product->id, 'quantity' => '1', 'unit_price' => null, 'discount' => '1']], 'payments' => $this->cashPayment('9.00')]), $seller);
        $this->assertSame('9.00', $sale->total);
        $this->assertSame('1.00', $sale->total_discount);
    }

    public function test_price_list_price_is_used(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $this->openSession();
        $list = $this->inContext(function () use ($product) {
            $list = PriceList::create(['name' => 'Mayorista']);
            ProductPrice::create(['product_id' => $product->id, 'price_list_id' => $list->id, 'price' => '8']);

            return $list;
        });

        $sale = $this->confirm($this->saleData($product, '2', ['price_list_id' => $list->id, 'payments' => $this->cashPayment('16.00')]));

        $this->assertSame('16.00', $sale->total);
    }

    public function test_credit_sale_with_installments_without_cash_session(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');

        $sale = $this->confirm($this->saleData($product, '10', [
            'customer_id' => $this->rucCustomer->id,
            'document_kind' => DocumentKind::Invoice,
            'payment_condition' => PaymentCondition::Credit,
            'installments' => [
                ['due_date' => now()->addDays(30)->toDateString(), 'amount' => '50.00'],
                ['due_date' => now()->addDays(60)->toDateString(), 'amount' => '50.00'],
            ],
        ]));

        $this->assertSame(PaymentStatus::Pending, $sale->payment_status);
        $this->assertSame('100.00', $sale->balance);
        $this->assertNull($sale->cash_session_id);
        $this->assertSame(2, $this->inContext(fn () => $sale->installments()->count()));
    }

    public function test_credit_rules(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $installments = [['due_date' => now()->addDays(30)->toDateString(), 'amount' => '10.00']];

        // Consumidor final no puede comprar al crédito.
        try {
            $this->confirm($this->saleData($product, '1', ['payment_condition' => PaymentCondition::Credit, 'installments' => $installments]));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer_id', $e->errors());
        }

        // Cuotas que no suman el saldo.
        try {
            $this->confirm($this->saleData($product, '2', ['customer_id' => $this->dniCustomer->id, 'payment_condition' => PaymentCondition::Credit, 'installments' => $installments]));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('installments', $e->errors());
        }

        // Línea de crédito.
        $this->inContext(fn () => $this->dniCustomer->update(['credit_limit' => '5']));
        try {
            $this->confirm($this->saleData($product, '1', ['customer_id' => $this->dniCustomer->id, 'payment_condition' => PaymentCondition::Credit, 'installments' => $installments]));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertStringContainsString('línea de crédito', $e->getMessage());
        }
    }

    public function test_credit_sale_with_initial_payment_requires_cash_session(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $data = $this->saleData($product, '3', [
            'customer_id' => $this->dniCustomer->id,
            'payment_condition' => PaymentCondition::Credit,
            'payments' => $this->cashPayment('10.00'),
            'installments' => [['due_date' => now()->addDays(15)->toDateString(), 'amount' => '20.00']],
        ]);

        try {
            $this->confirm($data);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payments', $e->errors());
        }

        $this->openSession();
        $sale = $this->confirm($data);

        $this->assertSame(PaymentStatus::Partial, $sale->payment_status);
        $this->assertSame('20.00', $sale->balance);
    }
}
