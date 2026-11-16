<?php

namespace App\Domain\Billing\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $electronic_document_id
 * @property int|null $product_id
 * @property int|null $source_item_id
 * @property int $line_number
 * @property string $code
 * @property string $description
 * @property string $unit_code
 * @property string|null $sunat_product_code
 * @property string $quantity
 * @property string $unit_price
 * @property string $unit_value
 * @property string $igv_affectation
 * @property string $discount
 * @property string $base
 * @property string $igv
 * @property bool $icbper_applies
 * @property string $icbper
 * @property string $total
 */
class ElectronicDocumentItem extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:6',
            'unit_value' => 'decimal:6',
            'discount' => 'decimal:2',
            'base' => 'decimal:2',
            'igv' => 'decimal:2',
            'icbper_applies' => 'boolean',
            'icbper' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }
}
