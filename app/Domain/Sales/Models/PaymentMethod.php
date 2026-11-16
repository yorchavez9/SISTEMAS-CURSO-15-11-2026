<?php

namespace App\Domain\Sales\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Sales\Enums\PaymentMethodKind;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property PaymentMethodKind $kind
 * @property bool $affects_cash
 * @property bool $requires_reference
 * @property bool $is_active
 * @property int $sort
 */
class PaymentMethod extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'kind' => PaymentMethodKind::class,
            'affects_cash' => 'boolean',
            'requires_reference' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** Solo el efectivo admite monto recibido mayor (vuelto). */
    public function givesChange(): bool
    {
        return $this->kind === PaymentMethodKind::Cash;
    }
}
