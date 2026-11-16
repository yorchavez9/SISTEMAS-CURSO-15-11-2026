<?php

namespace App\Domain\Customers\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $customer_id
 * @property string $address
 * @property string|null $ubigeo
 * @property bool $is_fiscal
 */
class CustomerAddress extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['is_fiscal' => 'boolean'];
    }
}
