<?php

namespace App\Domain\Billing\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sunat_batch_id
 * @property int $electronic_document_id
 * @property string|null $reason
 * @property string $result pendiente|aceptado|rechazado
 * @property string|null $result_message
 */
class SunatBatchItem extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    /**
     * @return BelongsTo<ElectronicDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ElectronicDocument::class, 'electronic_document_id');
    }

    /**
     * @return BelongsTo<SunatBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(SunatBatch::class, 'sunat_batch_id');
    }
}
