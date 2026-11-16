<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use Illuminate\Validation\ValidationException;

/**
 * Serie con la que se emite: la predeterminada activa de la sucursal para
 * ese tipo de comprobante (Configuración › Series); si no hay una marcada,
 * la primera activa.
 */
class BillingSeriesResolver
{
    public function for(Establishment $establishment, ElectronicDocumentType $type): DocumentSeries
    {
        return DocumentSeries::query()
            ->where('establishment_id', $establishment->id)
            ->where('document_type', $type->seriesType())
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('series')
            ->first()
            ?? throw ValidationException::withMessages([
                'document_kind' => "La sucursal {$establishment->name} no tiene una serie activa de {$type->label()}. Créala o sincronízala en Configuración › Series.",
            ]);
    }
}
