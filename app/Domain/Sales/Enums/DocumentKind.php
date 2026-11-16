<?php

namespace App\Domain\Sales\Enums;

/**
 * Tipo de comprobante elegido en el POS. La nota de venta es un documento
 * interno: no se envía a SUNAT.
 */
enum DocumentKind: string
{
    case Invoice = 'factura';
    case Receipt = 'boleta';
    case SaleNote = 'nota_venta';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Factura',
            self::Receipt => 'Boleta',
            self::SaleNote => 'Nota de venta',
        };
    }

    public function isElectronic(): bool
    {
        return $this !== self::SaleNote;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
