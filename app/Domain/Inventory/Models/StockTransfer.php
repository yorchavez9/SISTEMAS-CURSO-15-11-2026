<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Company\Settings\Preferences;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $number
 * @property int $from_warehouse_id
 * @property int $to_warehouse_id
 * @property string $status borrador|enviada|recibida|anulada
 * @property string|null $notes
 * @property int|null $created_by
 * @property CarbonInterface|null $sent_at
 * @property CarbonInterface|null $received_at
 * @property CarbonInterface|null $created_at
 */
class StockTransfer extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StockTransferItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function code(): string
    {
        return app(Preferences::class)->code('transfer_number_prefix', $this->number, (int) $this->getAttribute('company_id'));
    }
}
