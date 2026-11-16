<?php

namespace Tests\Feature\Inventory;

use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Services\InventoryService;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventoryServiceTest extends InventoryTestCase
{
    private function service(): InventoryService
    {
        return app(InventoryService::class);
    }

    public function test_entries_use_weighted_average_cost_and_exits_keep_it()
    {
        $product = $this->product();

        $this->inContext(function () use ($product) {
            $this->service()->move($this->main, MovementType::Entry, [['product' => $product, 'quantity' => '10', 'unit_cost' => '5.00']]);
            $this->service()->move($this->main, MovementType::Entry, [['product' => $product, 'quantity' => '30', 'unit_cost' => '7.00']]);
            [$exit] = $this->service()->move($this->main, MovementType::Exit, [['product' => $product, 'quantity' => '15']]);

            // (10×5 + 30×7) / 40 = 6.5
            $this->assertSame('6.500000', $exit->unit_cost);
            $this->assertSame('-15.0000', $exit->quantity);
            $this->assertSame('97.500000', $exit->total_cost);
        });

        $stock = $this->stock($this->main, $product);
        $this->assertSame('25.0000', $stock?->quantity);
        $this->assertSame('6.500000', $stock?->avg_cost);
        $this->assertKardexMatchesStock($this->main, $product);
    }

    public function test_negative_stock_is_blocked_unless_the_company_allows_it()
    {
        $product = $this->product();
        $this->inContext(fn () => $this->service()->move($this->main, MovementType::Entry, [['product' => $product, 'quantity' => '2', 'unit_cost' => '1']]));

        try {
            $this->inContext(fn () => $this->service()->move($this->main, MovementType::Exit, [['product' => $product, 'quantity' => '3']]));
            $this->fail('Debió bloquear el stock negativo.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Stock insuficiente', $e->getMessage());
        }

        $this->assertSame('2.0000', $this->stock($this->main, $product)?->quantity);

        $this->inContext(function () use ($product) {
            $this->company->settingsOrDefault()->update(['allow_negative_stock' => true]);
            $this->service()->move($this->main, MovementType::Exit, [['product' => $product, 'quantity' => '3']]);
        });

        $this->assertSame('-1.0000', $this->stock($this->main, $product)?->quantity);
        $this->assertKardexMatchesStock($this->main, $product);
    }

    public function test_a_failed_line_rolls_back_the_whole_movement()
    {
        $a = $this->product('A');
        $b = $this->product('B');
        $this->inContext(fn () => $this->service()->move($this->main, MovementType::Entry, [['product' => $a, 'quantity' => '5', 'unit_cost' => '1']]));

        try {
            $this->inContext(fn () => $this->service()->move($this->main, MovementType::Exit, [
                ['product' => $a, 'quantity' => '1'],
                ['product' => $b, 'quantity' => '1'], // sin stock
            ]));
        } catch (ValidationException) {
        }

        $this->assertSame('5.0000', $this->stock($this->main, $a)?->quantity);
        $this->assertSame(1, $this->inContext(fn () => StockMovement::query()->count()));
    }

    public function test_services_do_not_move_stock()
    {
        $service = $this->product('SERV', tracksStock: false);

        $this->expectException(ValidationException::class);
        $this->inContext(fn () => $this->service()->move($this->main, MovementType::Entry, [['product' => $service, 'quantity' => '1']]));
    }

    public function test_kardex_movements_are_immutable()
    {
        $product = $this->product();
        [$movement] = $this->inContext(fn () => $this->service()->move($this->main, MovementType::Entry, [['product' => $product, 'quantity' => '1', 'unit_cost' => '1']]));

        $this->expectException(LogicException::class);
        $this->inContext(fn () => $movement->update(['quantity' => '100']));
    }
}
