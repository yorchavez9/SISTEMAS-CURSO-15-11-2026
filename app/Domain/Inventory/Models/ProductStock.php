<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stock actual de un producto en un almacén. Solo lo modifica
 * InventoryService::move(); min_stock se edita aparte.
 *
 * @property int $id
 * @property int $product_id
 * @property int $warehouse_id
 * @property string $quantity
 * @property string $min_stock
 * @property string $avg_cost
 */
class ProductStock extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'min_stock' => 'decimal:4',
            'avg_cost' => 'decimal:6',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
