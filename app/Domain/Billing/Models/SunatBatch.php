<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\BatchKind;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Company\Concerns\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Comunicación de baja o resumen diario (con o sin anulación).
 *
 * @property int $id
 * @property int $company_id
 * @property BatchKind $kind
 * @property CarbonInterface $reference_date
 * @property int|null $api_id
 * @property string|null $ticket
 * @property string $idempotency_key
 * @property string $send_mode automatico|manual
 * @property ElectronicStatus $status
 * @property string|null $sunat_status
 * @property string|null $sunat_code
 * @property string|null $sunat_description
 * @property string|null $last_error
 * @property int $attempts
 * @property int $status_checks
 * @property CarbonInterface|null $next_check_at
 * @property CarbonInterface|null $accepted_at
 * @property CarbonInterface|null $effects_applied_at
 * @property int|null $user_id
 * @property CarbonInterface|null $created_at
 */
class SunatBatch extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'kind' => BatchKind::class,
            'status' => ElectronicStatus::class,
            'reference_date' => 'date',
            'next_check_at' => 'datetime',
            'accepted_at' => 'datetime',
            'effects_applied_at' => 'datetime',
        ];
    }

    public function code(): string
    {
        return ($this->kind === BatchKind::Voiding ? 'RA-' : 'RC-').$this->reference_date->format('Ymd').'-'.$this->id;
    }

    /**
     * @return HasMany<SunatBatchItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SunatBatchItem::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
