<?php

namespace App\Domain\Sales\Enums;

/**
 * Forma de pago del comprobante (`forma_pago` de la API: Contado / Credito).
 */
enum PaymentCondition: string
{
    case Cash = 'contado';
    case Credit = 'credito';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Contado',
            self::Credit => 'Crédito',
        };
    }
}
