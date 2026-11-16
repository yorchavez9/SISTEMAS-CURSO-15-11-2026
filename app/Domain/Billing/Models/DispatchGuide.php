<?php

namespace App\Domain\Billing\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Datos de traslado de una guía de remisión remitente.
 *
 * @property int $id
 * @property int $electronic_document_id
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string $transfer_reason
 * @property string $transport_mode 01 público | 02 privado
 * @property CarbonInterface $transfer_date
 * @property CarbonInterface|null $delivery_to_carrier_date
 * @property string $total_weight
 * @property string $weight_unit
 * @property int|null $packages
 * @property string $start_ubigeo
 * @property string $start_address
 * @property string|null $start_ruc
 * @property string|null $start_cod_local
 * @property string $end_ubigeo
 * @property string $end_address
 * @property string|null $end_ruc
 * @property string|null $end_cod_local
 * @property array{tipo_doc: string, num_doc: string, razon_social: string, nro_mtc: string|null}|null $carrier
 * @property array{placa: string, secundarios: list<string>}|null $vehicle
 * @property list<array{tipo: string, tipo_doc: string, num_doc: string, nombres: string, apellidos: string, licencia: string}>|null $drivers
 * @property list<string>|null $indicators
 */
class DispatchGuide extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
            'delivery_to_carrier_date' => 'date',
            'total_weight' => 'decimal:3',
            'carrier' => 'array',
            'vehicle' => 'array',
            'drivers' => 'array',
            'indicators' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ElectronicDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ElectronicDocument::class, 'electronic_document_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
