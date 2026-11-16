<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Producto o servicio. Precios con IGV incluido (como `precio_unitario`
 * de la API); se guardan como string decimal para no perder precisión.
 *
 * @property int $id
 * @property int|null $category_id
 * @property int $unit_id
 * @property string $type bien|servicio
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string|null $sunat_product_code
 * @property IgvAffectation $igv_affectation
 * @property bool $icbper_applies
 * @property string $purchase_price
 * @property string $sale_price
 * @property string|null $min_price
 * @property bool $tracks_stock
 * @property bool $is_active
 */
class Product extends Model
{
    use BelongsToCompany, SoftDeletes;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'igv_affectation' => IgvAffectation::class,
            'icbper_applies' => 'boolean',
            'purchase_price' => 'decimal:6',
            'sale_price' => 'decimal:6',
            'min_price' => 'decimal:6',
            'tracks_stock' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return HasMany<ProductBarcode, $this>
     */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    /**
     * @return HasMany<ProductPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    /**
     * @return HasMany<ProductImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderByDesc('is_primary')->orderBy('sort');
    }
}
