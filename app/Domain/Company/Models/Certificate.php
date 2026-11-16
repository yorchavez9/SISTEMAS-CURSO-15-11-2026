<?php

namespace App\Domain\Company\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Metadatos de un certificado subido a la API. El archivo .pfx y su
 * contraseña NO se guardan en el sistema.
 *
 * @property int $id
 * @property string $original_filename
 * @property int|null $uploaded_by
 * @property Carbon $uploaded_at
 * @property Carbon|null $valid_until
 * @property string $status
 * @property string|null $api_message
 */
class Certificate extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
            'valid_until' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
