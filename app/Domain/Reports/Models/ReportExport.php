<?php

namespace App\Domain\Reports\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Exportación de un reporte, generada en cola. El archivo vive en el disco
 * privado y solo lo descarga quien la pidió.
 *
 * @property int $id
 * @property string $uuid
 * @property int $company_id
 * @property int $user_id
 * @property string $report
 * @property string $format
 * @property array<string, mixed> $parameters
 * @property string $status
 * @property int|null $rows
 * @property string|null $disk
 * @property string|null $path
 * @property int|null $size
 * @property string|null $error
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $created_at
 */
class ReportExport extends Model
{
    use BelongsToCompany;

    public const PENDING = 'pendiente';

    public const PROCESSING = 'procesando';

    public const READY = 'listo';

    public const FAILED = 'error';

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['parameters' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::READY, self::FAILED], true);
    }
}
