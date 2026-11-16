<?php

namespace App\Console\Commands;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Inventory\Models\StockMovement;
use Brick\Math\BigDecimal;
use Illuminate\Console\Command;

/**
 * Invariante del inventario (docs/analisis/11 §3): para cada producto y
 * almacén, stock = saldo del último movimiento del kardex = suma de los
 * movimientos. Solo informa; no corrige nada.
 */
class VerifyInventory extends Command
{
    protected $signature = 'inventory:verify {--company= : RUC de una empresa (por defecto, todas)}';

    protected $description = 'Verifica que el stock cuadre con el kardex';

    public function handle(CompanyContext $context): int
    {
        $companies = Company::query()->when($this->option('company'), fn ($q, $ruc) => $q->where('ruc', $ruc))->get();
        $problems = 0;
        $checked = 0;

        foreach ($companies as $company) {
            $context->run($company, function () use (&$problems, &$checked, $company): void {
                ProductStock::query()->with(['product:id,code', 'warehouse:id,name'])->chunkById(500, function ($stocks) use (&$problems, &$checked, $company): void {
                    foreach ($stocks as $stock) {
                        $checked++;
                        $movements = StockMovement::query()->where('product_id', $stock->product_id)->where('warehouse_id', $stock->warehouse_id);
                        $sum = BigDecimal::of((string) ((clone $movements)->sum('quantity') ?: '0'));
                        $last = (clone $movements)->orderByDesc('id')->value('balance_quantity');
                        $quantity = BigDecimal::of((string) $stock->quantity);

                        if (! $sum->isEqualTo($quantity) || ($last !== null && ! BigDecimal::of((string) $last)->isEqualTo($quantity))) {
                            $problems++;
                            $this->error(sprintf('%s · %s en %s: stock %s, saldo del kardex %s, suma de movimientos %s',
                                $company->ruc, $stock->product?->code, $stock->warehouse?->name, $quantity, $last ?? '—', $sum));
                        }
                    }
                });
            });
        }

        if ($problems === 0) {
            $this->info("Inventario consistente: {$checked} saldo(s) verificados.");

            return self::SUCCESS;
        }

        $this->error("{$problems} saldo(s) no cuadran con el kardex.");

        return self::FAILURE;
    }
}
