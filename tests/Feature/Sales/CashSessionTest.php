<?php

namespace Tests\Feature\Sales;

use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Cash\Models\CashMovement;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Cash\Services\CashRegisterService;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Company\Models\Establishment;
use App\Domain\Security\SystemRole;
use Illuminate\Validation\ValidationException;
use LogicException;

class CashSessionTest extends SalesTestCase
{
    private function service(): CashSessionService
    {
        return app(CashSessionService::class);
    }

    public function test_only_one_open_session_per_register_and_per_user(): void
    {
        $this->openSession();
        $cashier = $this->companyUser(SystemRole::Cashier, $this->company);

        try {
            $this->openSession($cashier);
            $this->fail('La caja ya tenía turno.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('ya tiene un turno abierto', $e->getMessage());
        }

        $north = $this->inContext(fn () => app(CashRegisterService::class)->ensureDefaultFor(Establishment::query()->where('cod_local', '0001')->firstOrFail()));

        try {
            $this->inContext(fn () => $this->service()->open($this->admin, $north, '0'));
            $this->fail('El usuario ya tenía turno.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Ya tienes un turno', $e->getMessage());
        }

        $session = $this->inContext(fn () => $this->service()->open($cashier, $north, '50'));
        $this->assertTrue($session->isOpen());
    }

    public function test_open_with_denominations_sums_the_count(): void
    {
        $session = $this->inContext(fn () => $this->service()->open($this->admin, $this->register, '0', ['100' => 1, '20' => 2, '0.50' => 3]));

        $this->assertSame('141.50', $session->opening_amount);
        $this->assertSame(3, $this->inContext(fn () => $session->counts()->count()));
    }

    public function test_expected_cash_counts_only_cash_methods_and_close_requires_reason_on_difference(): void
    {
        $product = $this->product();
        $this->withStock($product, '10');
        $session = $this->openSession(amount: '100');
        $yape = $this->methodNamed('Yape');

        $this->confirm($this->saleData($product, '3', ['payments' => [
            ['payment_method_id' => $this->cashMethod()->id, 'amount' => '20.00', 'received_amount' => null, 'reference' => null],
            ['payment_method_id' => $yape->id, 'amount' => '10.00', 'received_amount' => null, 'reference' => null],
        ]]));

        $this->inContext(fn () => $this->service()->manualMovement($this->admin, $session, CashMovementType::ManualExpense, '15', 'Compra de útiles'));

        $this->assertSame('105.00', $this->inContext(fn () => $this->service()->expectedCash($session)));

        $summary = $this->inContext(fn () => $this->service()->summary($session));
        $this->assertSame('105.00', $summary['expected_cash']);
        $this->assertSame([['method' => 'Efectivo', 'affects_cash' => true, 'total' => '5.00'], ['method' => 'Yape', 'affects_cash' => false, 'total' => '10.00']], $summary['by_method']);

        try {
            $this->inContext(fn () => $this->service()->close($this->admin, $session, '100', null, null));
            $this->fail('Con diferencia debe pedir motivo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('difference_reason', $e->errors());
        }

        $closed = $this->inContext(fn () => $this->service()->close($this->admin, $session, '100', null, 'Faltante por vuelto mal dado'));

        $this->assertSame(CashSession::CLOSED, $closed->status);
        $this->assertSame('105.00', $closed->expected_cash);
        $this->assertSame('-5.00', $closed->difference);

        // Cerrada: no admite más movimientos ni ventas al contado.
        $this->expectException(ValidationException::class);
        $this->inContext(fn () => $this->service()->manualMovement($this->admin, $session, CashMovementType::ManualIncome, '1', 'x'));
    }

    public function test_withdrawal_cannot_exceed_cash_and_movements_are_immutable(): void
    {
        $session = $this->openSession(amount: '50');

        try {
            $this->inContext(fn () => $this->service()->manualMovement($this->admin, $session, CashMovementType::Withdrawal, '60', 'Depósito'));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $movement = $this->inContext(fn () => $this->service()->manualMovement($this->admin, $session, CashMovementType::Withdrawal, '30', 'Depósito al banco'));
        $this->assertSame('-30.00', $movement->amount);

        $this->expectException(LogicException::class);
        $this->inContext(fn () => CashMovement::query()->findOrFail($movement->id)->update(['amount' => '0']));
    }

    public function test_close_with_exact_count_has_no_difference(): void
    {
        $session = $this->openSession(amount: '20');

        $closed = $this->inContext(fn () => $this->service()->close($this->admin, $session, null, ['10' => 2], null));

        $this->assertSame('0.00', $closed->difference);
        $this->assertNull($closed->difference_reason);
    }
}
