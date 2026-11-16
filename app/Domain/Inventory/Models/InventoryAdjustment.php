<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Inventory\Enums\AdjustmentKind;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $number
 * @property int $warehouse_id
 * @property AdjustmentKind $kind
 * @property string $reason
 * @property string $status borrador|aprobado|anulado
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $approved_by
 * @property CarbonInterface|null $approved_at
 * @property CarbonInterface|null $created_at
 */
class InventoryAdjustment extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'kind' => AdjustmentKind::class,
            'approved_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<InventoryAdjustmentItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryAdjustmentItem::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function code(): string
    {
        return app(Preferences::class)->code('adjustment_number_prefix', $this->number, (int) $this->getAttribute('company_id'));
    }
}
