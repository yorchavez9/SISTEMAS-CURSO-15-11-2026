<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Inventory\Enums\MovementType;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Movimiento del kardex. INMUTABLE: los errores se corrigen con un
 * movimiento inverso (docs/analisis/07 §3).
 *
 * @property int $id
 * @property int $product_id
 * @property int $warehouse_id
 * @property MovementType $type
 * @property string $quantity con signo
 * @property string $unit_cost
 * @property string $total_cost
 * @property string $balance_quantity
 * @property string $balance_avg_cost
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string|null $notes
 * @property int|null $user_id
 * @property CarbonInterface $occurred_at
 */
class StockMovement extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Los movimientos del kardex no se modifican.'));
        static::deleting(fn () => throw new LogicException('Los movimientos del kardex no se eliminan.'));
    }

    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:6',
            'total_cost' => 'decimal:6',
            'balance_quantity' => 'decimal:4',
            'balance_avg_cost' => 'decimal:6',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }
}
