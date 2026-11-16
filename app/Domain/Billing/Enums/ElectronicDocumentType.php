<?php

namespace App\Domain\Billing\Enums;

use App\Domain\Company\Enums\SeriesType;
use App\Domain\Sales\Enums\DocumentKind;

/**
 * Tipo de comprobante (catálogo 01 SUNAT) y su recurso en la API.
 */
enum ElectronicDocumentType: string
{
    case Invoice = '01';
    case Receipt = '03';
    case CreditNote = '07';
    case DebitNote = '08';
    case DispatchGuide = '09';

    public static function fromSaleKind(DocumentKind $kind): ?self
    {
        return match ($kind) {
            DocumentKind::Invoice => self::Invoice,
            DocumentKind::Receipt => self::Receipt,
            DocumentKind::SaleNote => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Factura',
            self::Receipt => 'Boleta',
            self::CreditNote => 'Nota de crédito',
            self::DebitNote => 'Nota de débito',
            self::DispatchGuide => 'Guía de remisión',
        };
    }

    /** Recurso REST de la API (#46, #85, #107, #122). */
    public function resource(): string
    {
        return match ($this) {
            self::Invoice => 'facturas',
            self::Receipt => 'boletas',
            self::CreditNote => 'notas-credito',
            self::DebitNote => 'notas-debito',
            self::DispatchGuide => 'guias-remision',
        };
    }

    public function seriesType(): SeriesType
    {
        return match ($this) {
            self::Invoice => SeriesType::Invoice,
            self::Receipt => SeriesType::Receipt,
            self::CreditNote => SeriesType::CreditNote,
            self::DebitNote => SeriesType::DebitNote,
            self::DispatchGuide => SeriesType::DispatchGuide,
        };
    }

    public function isNote(): bool
    {
        return $this === self::CreditNote || $this === self::DebitNote;
    }

    /** Documentos sobre los que se emiten notas. */
    public function acceptsNotes(): bool
    {
        return $this === self::Invoice || $this === self::Receipt;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
