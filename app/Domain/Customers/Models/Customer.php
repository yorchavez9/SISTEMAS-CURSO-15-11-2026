<?php

namespace App\Domain\Customers\Models;

use App\Domain\Catalog\Models\PriceList;
use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Customers\Enums\IdentityDocumentType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property IdentityDocumentType $document_type
 * @property string $document_number
 * @property string $name
 * @property string|null $trade_name
 * @property string|null $email
 * @property string|null $phone
 * @property int|null $price_list_id
 * @property string|null $credit_limit
 * @property int|null $credit_days
 * @property string|null $taxpayer_status
 * @property string|null $taxpayer_condition
 * @property string $source manual|consulta_api|sistema
 * @property CarbonInterface|null $verified_at
 * @property bool $is_active
 */
class Customer extends Model
{
    use BelongsToCompany, SoftDeletes;

    /** Cliente genérico para boletas sin identificar (ejemplo #87 de la colección). */
    public const FINAL_CONSUMER_NUMBER = '99999999';

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'document_type' => IdentityDocumentType::class,
            'credit_limit' => 'decimal:2',
            'verified_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<CustomerAddress, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    /**
     * @return HasOne<CustomerAddress, $this>
     */
    public function fiscalAddress(): HasOne
    {
        return $this->hasOne(CustomerAddress::class)->where('is_fiscal', true);
    }

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function isFinalConsumer(): bool
    {
        return $this->document_type === IdentityDocumentType::Other
            && $this->document_number === self::FINAL_CONSUMER_NUMBER;
    }
}
