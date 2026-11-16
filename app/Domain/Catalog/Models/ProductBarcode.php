<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_id
 * @property string $barcode
 */
class ProductBarcode extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];
}
