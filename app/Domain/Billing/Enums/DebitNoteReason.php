<?php

namespace App\Domain\Billing\Enums;

/**
 * Motivos de nota de débito (catálogo 10 SUNAT). Siempre con líneas libres.
 */
enum DebitNoteReason: string
{
    case LateInterest = '01';
    case ValueIncrease = '02';
    case Penalty = '03';
    case ExportAdjustment = '11';
    case IvapAdjustment = '12';

    public function label(): string
    {
        return match ($this) {
            self::LateInterest => 'Intereses por mora',
            self::ValueIncrease => 'Aumento en el valor',
            self::Penalty => 'Penalidades / otros conceptos',
            self::ExportAdjustment => 'Ajustes de operaciones de exportación',
            self::IvapAdjustment => 'Ajustes afectos al IVAP',
        };
    }

    /**
     * @return 'amount'
     */
    public function mode(): string
    {
        return 'amount';
    }

    /**
     * Claves numéricas («10», «11»…) quedan como enteros en PHP: los
     * consumidores las convierten a texto.
     *
     * @return array<int|string, string>
     */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $case) {
            $labels[$case->value] = $case->value.' · '.$case->label();
        }

        return $labels;
    }
}
