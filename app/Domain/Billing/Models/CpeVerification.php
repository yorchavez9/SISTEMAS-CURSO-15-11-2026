<?php

namespace App\Domain\Billing\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Verificación de un comprobante en SUNAT (propio o de un proveedor).
 *
 * @property int $id
 * @property int|null $electronic_document_id
 * @property int|null $user_id
 * @property string $issuer_ruc
 * @property string $document_type
 * @property string $series
 * @property int $number
 * @property CarbonInterface $issue_date
 * @property string $total
 * @property string|null $status
 * @property string|null $message
 * @property array<string, mixed>|null $details
 * @property CarbonInterface|null $created_at
 */
class CpeVerification extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['issue_date' => 'date', 'total' => 'decimal:2', 'details' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'aceptado' => 'Aceptado',
            'anulado' => 'Anulado',
            'no_existe' => 'No existe en SUNAT',
            'autorizado' => 'Autorizado',
            'no_autorizado' => 'No autorizado',
            default => 'Sin respuesta clara',
        };
    }
}
