<?php

namespace Tests\Feature\Sales;

use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Cash\Models\CashMovement;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Sales\Actions\CollectPaymentAction;
use App\Domain\Sales\Actions\VoidSaleAction;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Sale;
use Illuminate\Validation\ValidationException;

class VoidAndCollectTest extends SalesTestCase
{
    public function test_void_returns_stock_at_original_cost_and_refunds_cash(): void
    {
        $product = $this->product();
        $this->withStock($product, '10', '4');
        $session = $this->openSession(amount: '0');
        $sale = $this->confirm($this->saleData($product, '3', ['payments' => $this->cashPayment('30.00')]));

        $voided = $this->inContext(fn () => app(VoidSaleAction::class)->execute($this->admin, $sale, 'Cliente desistió'));

        $this->assertSame(SaleStatus::Voided, $voided->status);
        $this->assertSame('10.0000', $this->stock($this->main, $product)?->quantity);
        $this->assertKardexMatchesStock($this->main, $product);

        $this->inContext(function () use ($sale, $session) {
            $return = StockMovement::query()->where('type', MovementType::SaleReturn)->firstOrFail();
            $this->assertSame('4.000000', $return->unit_cost);

            $refund = CashMovement::query()->where('type', CashMovementType::SaleRefund)->firstOrFail();
            $this->assertSame('-30.00', $refund->amount);
            $this->assertSame('0.00', app(CashSessionService::class)->expectedCash($session));
            $this->assertSame('anulado', $sale->payments()->firstOrFail()->status);
        });

        $this->expectException(ValidationException::class);
        $this->inContext(fn () => app(VoidSaleAction::class)->execute($this->admin, $sale, 'Otra vez'));
    }

    public function test_collect_credit_applies_to_installments_in_order(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $sale = $this->confirm($this->saleData($product, '10', [
            'customer_id' => $this->rucCustomer->id,
            'document_kind' => DocumentKind::Invoice,
            'payment_condition' => PaymentCondition::Credit,
            'installments' => [
                ['due_date' => now()->addDays(30)->toDateString(), 'amount' => '60.00'],
                ['due_date' => now()->addDays(60)->toDateString(), 'amount' => '40.00'],
            ],
        ]));

        $collect = fn (string $amount) => $this->inContext(fn () => app(CollectPaymentAction::class)->execute($this->admin, $sale, [
            'payment_method_id' => $this->cashMethod()->id, 'amount' => $amount, 'received_amount' => null, 'reference' => null,
        ]));

        try {
            $collect('10');
            $this->fail('Sin caja no se cobra.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $this->openSession();
        $collect('70');

        $this->inContext(function () use ($sale) {
            $fresh = Sale::query()->findOrFail($sale->id);
            $this->assertSame('30.00', $fresh->balance);
            $this->assertSame(PaymentStatus::Partial, $fresh->payment_status);

            $installments = $fresh->installments()->get();
            $this->assertSame('pagada', $installments[0]->status);
            $this->assertSame('parcial', $installments[1]->status);
            $this->assertSame('10.00', $installments[1]->paid_amount);
        });

        try {
            $collect('30.01');
            $this->fail('No se cobra más que el saldo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $collect('30');
        $this->assertSame(PaymentStatus::Paid, $this->inContext(fn () => Sale::query()->findOrFail($sale->id)->payment_status));
    }
}
