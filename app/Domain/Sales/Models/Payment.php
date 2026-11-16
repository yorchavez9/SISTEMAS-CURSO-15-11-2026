<?php

namespace App\Domain\Sales\Models;

use App\Domain\Cash\Models\CashSession;
use App\Domain\Company\Concerns\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pago de una venta (puede haber varios: pago mixto o cobros de crédito).
 *
 * @property int $id
 * @property int $sale_id
 * @property int $payment_method_id
 * @property int|null $cash_session_id
 * @property string $amount
 * @property string|null $received_amount
 * @property string|null $change_amount
 * @property string|null $reference
 * @property CarbonInterface $paid_at
 * @property int|null $user_id
 * @property string $status confirmado|anulado
 */
class Payment extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'received_amount' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<CashSession, $this>
     */
    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
