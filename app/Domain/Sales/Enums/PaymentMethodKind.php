<?php

namespace App\Domain\Sales\Enums;

/**
 * Naturaleza del medio de pago. Solo `efectivo` admite vuelto; los nombres
 * y demás atributos los define cada empresa.
 */
enum PaymentMethodKind: string
{
    case Cash = 'efectivo';
    case Card = 'tarjeta';
    case Wallet = 'billetera';
    case Transfer = 'transferencia';
    case Other = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Efectivo (da vuelto)',
            self::Card => 'Tarjeta',
            self::Wallet => 'Billetera digital',
            self::Transfer => 'Transferencia / depósito',
            self::Other => 'Otro',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
