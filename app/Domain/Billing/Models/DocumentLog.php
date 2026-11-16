<?php

namespace App\Domain\Billing\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Bitácora del comprobante. INMUTABLE.
 *
 * @property int $id
 * @property int $electronic_document_id
 * @property string $event
 * @property string $level info|warning|error
 * @property string $message
 * @property array<string, mixed>|null $context
 * @property int|null $user_id
 * @property CarbonInterface|null $created_at
 */
class DocumentLog extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La bitácora del comprobante no se modifica.'));
    }

    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
