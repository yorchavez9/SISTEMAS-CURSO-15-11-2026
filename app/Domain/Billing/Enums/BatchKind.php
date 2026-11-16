<?php

namespace App\Domain\Billing\Enums;

/**
 * Lotes que se envían a SUNAT por ticket.
 */
enum BatchKind: string
{
    case Voiding = 'baja';
    case SummaryVoiding = 'resumen_anulacion';
    case Summary = 'resumen';

    public function label(): string
    {
        return match ($this) {
            self::Voiding => 'Comunicación de baja (RA)',
            self::SummaryVoiding => 'Resumen de anulación (RC)',
            self::Summary => 'Resumen diario de boletas (RC)',
        };
    }

    /** Recurso REST (#135–#144, #145–#155). */
    public function resource(): string
    {
        return $this === self::Voiding ? 'anulaciones' : 'resumenes';
    }

    public function voids(): bool
    {
        return $this !== self::Summary;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
