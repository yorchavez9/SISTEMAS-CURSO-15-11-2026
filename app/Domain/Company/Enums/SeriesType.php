<?php

namespace App\Domain\Company\Enums;

/**
 * Tipos de serie con los valores que usa la API en POST /series (#19).
 * Prefijos según la descripción de #19 y las notas de las carpetas 6/7:
 * F factura, B boleta, FC/BC nota de crédito, FD/BD nota de débito,
 * T guía remitente, V guía transportista, R retención, P percepción.
 */
enum SeriesType: string
{
    case Invoice = 'factura';
    case Receipt = 'boleta';
    case CreditNote = 'nota_credito';
    case DebitNote = 'nota_debito';
    case DispatchGuide = 'guia_remision';
    case CarrierGuide = 'guia_transportista';
    case Retention = 'retencion';
    case Perception = 'percepcion';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Factura',
            self::Receipt => 'Boleta',
            self::CreditNote => 'Nota de crédito',
            self::DebitNote => 'Nota de débito',
            self::DispatchGuide => 'Guía de remisión remitente',
            self::CarrierGuide => 'Guía de remisión transportista',
            self::Retention => 'Comprobante de retención',
            self::Perception => 'Comprobante de percepción',
        };
    }

    /** Código SUNAT (catálogo 01). */
    public function sunatCode(): string
    {
        return match ($this) {
            self::Invoice => '01',
            self::Receipt => '03',
            self::CreditNote => '07',
            self::DebitNote => '08',
            self::DispatchGuide => '09',
            self::CarrierGuide => '31',
            self::Retention => '20',
            self::Perception => '40',
        };
    }

    /**
     * Patrón válido de la serie (4 caracteres alfanuméricos).
     */
    public function pattern(): string
    {
        return match ($this) {
            self::Invoice => '/^F[A-Z0-9]{3}$/',
            self::Receipt => '/^B[A-Z0-9]{3}$/',
            self::CreditNote => '/^(FC|BC|F|B)[A-Z0-9]{2,3}$/',
            self::DebitNote => '/^(FD|BD|F|B)[A-Z0-9]{2,3}$/',
            self::DispatchGuide => '/^T[A-Z0-9]{3}$/',
            self::CarrierGuide => '/^V[A-Z0-9]{3}$/',
            self::Retention => '/^R[A-Z0-9]{3}$/',
            self::Perception => '/^P[A-Z0-9]{3}$/',
        };
    }

    public function example(): string
    {
        return match ($this) {
            self::Invoice => 'F001',
            self::Receipt => 'B001',
            self::CreditNote => 'FC01',
            self::DebitNote => 'FD01',
            self::DispatchGuide => 'T001',
            self::CarrierGuide => 'V001',
            self::Retention => 'R001',
            self::Perception => 'P001',
        };
    }

    /**
     * Tipos que el sistema usa en su alcance inicial (docs/analisis/12).
     *
     * @return list<self>
     */
    public static function inScope(): array
    {
        return [self::Invoice, self::Receipt, self::CreditNote, self::DebitNote, self::DispatchGuide];
    }
}
