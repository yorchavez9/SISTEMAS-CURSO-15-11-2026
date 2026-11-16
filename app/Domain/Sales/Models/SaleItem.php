<?php

namespace App\Domain\Sales\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea de venta con copia de los datos del producto.
 *
 * @property int $id
 * @property int $sale_id
 * @property int $product_id
 * @property int $line_number
 * @property string $code
 * @property string $description
 * @property string $unit_code
 * @property string|null $sunat_product_code
 * @property string $igv_affectation
 * @property bool $tracks_stock
 * @property string $quantity
 * @property string $unit_price
 * @property string $unit_value
 * @property string $discount_amount
 * @property string $base_amount
 * @property string $igv_amount
 * @property string $icbper_amount
 * @property string $total
 */
class SaleItem extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'tracks_stock' => 'boolean',
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:6',
            'unit_value' => 'decimal:6',
            'discount_amount' => 'decimal:2',
            'base_amount' => 'decimal:2',
            'igv_amount' => 'decimal:2',
            'icbper_amount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
