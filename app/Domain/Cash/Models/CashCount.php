<?php

namespace App\Domain\Cash\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Arqueo por denominación. Las denominaciones válidas son una preferencia
 * de la empresa (`cash_denominations`).
 *
 * @property int $id
 * @property int $cash_session_id
 * @property string $stage apertura|cierre
 * @property string $denomination
 * @property int $quantity
 * @property string $subtotal
 */
class CashCount extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'denomination' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }
}
