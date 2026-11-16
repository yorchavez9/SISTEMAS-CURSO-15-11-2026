<?php

namespace App\Domain\Billing\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Archivo descargado de la API (XML, CDR o PDF) en el disco privado.
 *
 * @property int $id
 * @property string $uuid
 * @property int $electronic_document_id
 * @property string $kind xml|cdr|pdf_a4|pdf_a5|pdf_ticket-80|pdf_ticket-58
 * @property string $disk
 * @property string $path
 * @property string|null $mime
 * @property int $size
 * @property string $sha256
 * @property CarbonInterface $downloaded_at
 */
class DocumentFile extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['downloaded_at' => 'datetime'];
    }
}
