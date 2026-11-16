<?php

namespace App\Domain\Customers\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro de consultas DNI/RUC (auditoría y control de uso de la API).
 *
 * @property int $id
 * @property string $document_type
 * @property string $document_number
 * @property string $result encontrado|no_encontrado|error
 * @property array<string, mixed>|null $response_snapshot
 * @property int|null $user_id
 */
class CustomerLookup extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['response_snapshot' => 'array'];
    }
}
