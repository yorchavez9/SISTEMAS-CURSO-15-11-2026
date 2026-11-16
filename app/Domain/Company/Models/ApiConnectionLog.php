<?php

namespace App\Domain\Company\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $kind validacion|prueba|rotacion
 * @property string $result
 * @property int|null $http_status
 * @property int|null $duration_ms
 * @property string|null $message
 * @property int|null $user_id
 * @property Carbon|null $created_at
 */
class ApiConnectionLog extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id'];
}
