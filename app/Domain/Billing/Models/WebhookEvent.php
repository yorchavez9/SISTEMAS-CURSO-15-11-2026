<?php

namespace App\Domain\Billing\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Notificación recibida de la API. Es solo un aviso: el estado real se
 * vuelve a consultar con GET.
 *
 * @property int $id
 * @property int $company_id
 * @property string|null $ip
 * @property array<string, mixed>|null $payload
 * @property string|null $result
 * @property CarbonInterface|null $processed_at
 * @property CarbonInterface|null $created_at
 */
class WebhookEvent extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'processed_at' => 'datetime'];
    }
}
