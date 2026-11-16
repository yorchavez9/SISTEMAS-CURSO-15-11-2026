<?php

namespace App\Domain\Company\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Sucursal / establecimiento anexo.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $api_id
 * @property string $cod_local
 * @property string $name
 * @property string $address
 * @property string|null $ubigeo
 * @property string|null $phone
 * @property string|null $email
 * @property bool $is_main
 * @property bool $is_default
 * @property bool $is_active
 * @property Carbon|null $synced_at
 */
class Establishment extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'is_main' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<DocumentSeries, $this>
     */
    public function series(): HasMany
    {
        return $this->hasMany(DocumentSeries::class);
    }
}
