<?php

namespace App\Domain\Billing\Enums;

/**
 * Estado interno del comprobante (docs/analisis/06 §5). Es distinto de
 * `sunat_status`, que replica lo que informa la API.
 */
enum ElectronicStatus: string
{
    case Pending = 'por_emitir';
    case Sending = 'enviando';
    case Registered = 'registrado';
    case Accepted = 'aceptado';
    case Rejected = 'rechazado';
    case ValidationError = 'error_validacion';
    case Uncertain = 'incierto';
    case NeedsReview = 'requiere_revision';
    case Voided = 'anulado';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Por emitir',
            self::Sending => 'Emitiendo',
            self::Registered => 'En SUNAT (pendiente)',
            self::Accepted => 'Aceptado',
            self::Rejected => 'Rechazado por SUNAT',
            self::ValidationError => 'Error de validación',
            self::Uncertain => 'Resultado incierto',
            self::NeedsReview => 'Requiere revisión',
            self::Voided => 'Anulado',
        };
    }

    /** Estados en los que se puede (re)intentar la emisión. */
    public function canIssue(): bool
    {
        return in_array($this, [self::Pending, self::ValidationError], true);
    }

    /** Estados que se siguen consultando en la API. */
    public function isTracked(): bool
    {
        return in_array($this, [self::Registered, self::Uncertain], true);
    }

    /** El comprobante no existe para SUNAT: la venta se puede anular en local. */
    public function allowsLocalVoid(): bool
    {
        return in_array($this, [self::Pending, self::ValidationError, self::Rejected, self::Voided], true);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
