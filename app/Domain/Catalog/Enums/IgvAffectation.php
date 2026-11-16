<?php

namespace App\Domain\Catalog\Enums;

/**
 * Afectación del IGV (catálogo 07 SUNAT) para el maestro de productos.
 * Las variantes gratuitas (11–16, 21, 31–37) se eligen por línea al vender
 * (bonificaciones, retiros), no en el producto.
 */
enum IgvAffectation: string
{
    case Taxed = '10';
    case Ivap = '17';
    case Exempt = '20';
    case Unaffected = '30';
    case Export = '40';

    public function label(): string
    {
        return match ($this) {
            self::Taxed => 'Gravado (IGV)',
            self::Ivap => 'Gravado IVAP (arroz pilado)',
            self::Exempt => 'Exonerado',
            self::Unaffected => 'Inafecto',
            self::Export => 'Exportación',
        };
    }

    public function isTaxed(): bool
    {
        return $this === self::Taxed || $this === self::Ivap;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->value.' · '.$case->label()], self::cases());
    }
}
