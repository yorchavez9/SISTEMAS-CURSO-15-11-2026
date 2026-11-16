<?php

namespace App\Domain\Company\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $scope
 * @property int|null $triggered_by
 * @property string $status borrador|aplicado|descartado|fallido|sin_cambios
 * @property array<string, int>|null $summary
 * @property string|null $error_message
 * @property Carbon|null $applied_at
 * @property Carbon|null $created_at
 */
class ApiSyncLog extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'applied_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ApiSyncChange, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ApiSyncChange::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
