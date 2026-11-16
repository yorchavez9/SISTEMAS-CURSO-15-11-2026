<?php

namespace App\Domain\Company\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una diferencia entre la API y los datos locales. Solo se aplica si el
 * usuario la selecciona.
 *
 * @property int $id
 * @property int $api_sync_log_id
 * @property string $entity company|establishment|series
 * @property string $entity_key
 * @property string $label
 * @property string $action importar|actualizar|desactivar
 * @property array<string, mixed>|null $local_values
 * @property array<string, mixed>|null $remote_values
 * @property string $status pendiente|aplicado|omitido
 */
class ApiSyncChange extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'local_values' => 'array',
            'remote_values' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ApiSyncLog, $this>
     */
    public function log(): BelongsTo
    {
        return $this->belongsTo(ApiSyncLog::class, 'api_sync_log_id');
    }
}
