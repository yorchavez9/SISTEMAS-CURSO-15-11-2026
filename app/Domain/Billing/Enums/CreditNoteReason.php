<?php

namespace App\Domain\Billing\Enums;

/**
 * Motivos de nota de crédito (catálogo 09 SUNAT). El motivo 13 (ajuste de
 * montos o fechas de pago) no se ofrece: la colección no trae ejemplo.
 *
 * Modo del asistente:
 * - total: copia íntegra del documento afectado (sin edición);
 * - items: ítems del documento con cantidad y precio editables (con topes);
 * - amount: líneas libres (descripción, importe, afectación).
 */
enum CreditNoteReason: string
{
    case Cancellation = '01';
    case RucError = '02';
    case DescriptionError = '03';
    case GlobalDiscount = '04';
    case ItemDiscount = '05';
    case TotalReturn = '06';
    case ItemReturn = '07';
    case Bonus = '08';
    case ValueDecrease = '09';
    case Other = '10';
    case ExportAdjustment = '11';
    case IvapAdjustment = '12';

    public function label(): string
    {
        return match ($this) {
            self::Cancellation => 'Anulación de la operación',
            self::RucError => 'Anulación por error en el RUC',
            self::DescriptionError => 'Corrección por error en la descripción',
            self::GlobalDiscount => 'Descuento global',
            self::ItemDiscount => 'Descuento por ítem',
            self::TotalReturn => 'Devolución total',
            self::ItemReturn => 'Devolución por ítem',
            self::Bonus => 'Bonificación',
            self::ValueDecrease => 'Disminución en el valor',
            self::Other => 'Otros conceptos',
            self::ExportAdjustment => 'Ajustes de operaciones de exportación',
            self::IvapAdjustment => 'Ajustes afectos al IVAP',
        };
    }

    /**
     * @return 'total'|'items'|'amount'
     */
    public function mode(): string
    {
        return match ($this) {
            self::Cancellation, self::RucError, self::TotalReturn => 'total',
            self::DescriptionError, self::ItemDiscount, self::ItemReturn, self::Bonus, self::ValueDecrease => 'items',
            default => 'amount',
        };
    }

    /** La operación queda anulada (la venta pasa a «anulada»). */
    public function cancelsSale(): bool
    {
        return $this === self::Cancellation || $this === self::RucError;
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
