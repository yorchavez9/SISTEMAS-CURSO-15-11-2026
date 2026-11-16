<?php

namespace App\Domain\Cash\Models;

use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Sales\Models\PaymentMethod;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Movimiento de caja. INMUTABLE: se corrige con un movimiento inverso.
 *
 * @property int $id
 * @property int $cash_session_id
 * @property CashMovementType $type
 * @property int $payment_method_id
 * @property string $amount con signo
 * @property string $concept
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $user_id
 * @property CarbonInterface|null $created_at
 */
class CashMovement extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Los movimientos de caja no se modifican.'));
        static::deleting(fn () => throw new LogicException('Los movimientos de caja no se eliminan.'));
    }

    protected function casts(): array
    {
        return [
            'type' => CashMovementType::class,
            'amount' => 'decimal:2',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
