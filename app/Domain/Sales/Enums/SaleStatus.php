<?php

namespace App\Domain\Sales\Enums;

/**
 * Estado de la venta. Las devoluciones parciales y totales llegan con las
 * notas de crédito (Fase 8).
 */
enum SaleStatus: string
{
    case Completed = 'completada';
    case Voided = 'anulada';
    case PartiallyReturned = 'devuelta_parcial';
    case Returned = 'devuelta_total';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Completada',
            self::Voided => 'Anulada',
            self::PartiallyReturned => 'Devolución parcial',
            self::Returned => 'Devuelta',
        };
    }
}
