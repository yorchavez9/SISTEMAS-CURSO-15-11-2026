<?php

namespace App\Domain\Company\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Company\Enums\SeriesType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $establishment_id
 * @property int|null $api_id
 * @property SeriesType $document_type
 * @property string $series
 * @property int $last_number
 * @property string $numbering_mode
 * @property bool $is_default
 * @property bool $is_active
 * @property Carbon|null $synced_at
 */
class DocumentSeries extends Model
{
    use BelongsToCompany;

    protected $table = 'document_series';

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'document_type' => SeriesType::class,
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Establishment, $this>
     */
    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }
}
