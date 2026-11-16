<?php

namespace App\Domain\Sales\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Cuota de una venta al crédito (`cuotas[]` de la API).
 *
 * @property int $id
 * @property int $sale_id
 * @property int $number
 * @property CarbonInterface $due_date
 * @property string $amount
 * @property string $paid_amount
 * @property string $status pendiente|parcial|pagada
 */
class SaleInstallment extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }
}
