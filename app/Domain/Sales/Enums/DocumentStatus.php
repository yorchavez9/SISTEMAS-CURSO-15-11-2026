<?php

namespace App\Domain\Sales\Enums;

/**
 * Estado resumido del comprobante desde la venta. El detalle fiscal vive en
 * `electronic_documents`.
 */
enum DocumentStatus: string
{
    case NotApplicable = 'no_aplica';
    case Pending = 'por_emitir';
    case Sent = 'en_proceso';
    case Issued = 'emitido';
    case Failed = 'con_error';
    case Voided = 'anulado';

    public function label(): string
    {
        return match ($this) {
            self::NotApplicable => 'No aplica',
            self::Pending => 'Por emitir',
            self::Sent => 'En proceso',
            self::Issued => 'Emitido',
            self::Failed => 'Con error',
            self::Voided => 'Anulado',
        };
    }
}
