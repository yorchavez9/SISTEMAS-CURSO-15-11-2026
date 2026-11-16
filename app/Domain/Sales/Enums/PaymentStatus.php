<?php

namespace App\Domain\Sales\Enums;

enum PaymentStatus: string
{
    case Paid = 'pagada';
    case Partial = 'parcial';
    case Pending = 'pendiente';

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Pagada',
            self::Partial => 'Pago parcial',
            self::Pending => 'Pendiente',
        };
    }
}
