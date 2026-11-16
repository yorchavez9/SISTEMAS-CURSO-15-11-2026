<?php

namespace App\Domain\Customers\Enums;

use App\Rules\Ruc;

/**
 * Tipo de documento de identidad (catálogo 06 SUNAT), con los códigos que
 * usa la API (`tipo_doc`, `tipo` en /buscar-documento #32).
 */
enum IdentityDocumentType: string
{
    case Other = '0';
    case Dni = '1';
    case ForeignerCard = '4';
    case Ruc = '6';
    case Passport = '7';

    public function label(): string
    {
        return match ($this) {
            self::Other => 'Otros / sin documento',
            self::Dni => 'DNI',
            self::ForeignerCard => 'Carné de extranjería',
            self::Ruc => 'RUC',
            self::Passport => 'Pasaporte',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Other => 'Otro',
            self::Dni => 'DNI',
            self::ForeignerCard => 'CE',
            self::Ruc => 'RUC',
            self::Passport => 'Pasaporte',
        };
    }

    /** Solo DNI y RUC se pueden consultar en SUNAT/RENIEC. */
    public function canLookup(): bool
    {
        return $this === self::Dni || $this === self::Ruc;
    }

    public function isValidNumber(string $number): bool
    {
        return match ($this) {
            self::Dni => preg_match('/^\d{8}$/', $number) === 1,
            self::Ruc => Ruc::isValid($number),
            self::ForeignerCard, self::Passport => preg_match('/^[A-Z0-9]{4,12}$/', $number) === 1,
            self::Other => preg_match('/^[A-Z0-9-]{1,15}$/', $number) === 1,
        };
    }

    public function formatHint(): string
    {
        return match ($this) {
            self::Dni => '8 dígitos',
            self::Ruc => '11 dígitos con dígito verificador válido',
            self::ForeignerCard, self::Passport => 'entre 4 y 12 letras o números',
            self::Other => 'hasta 15 letras o números',
        };
    }

    /**
     * @return list<array{value: string, label: string, short: string, lookup: bool}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case) => [
            'value' => $case->value,
            'label' => $case->label(),
            'short' => $case->shortLabel(),
            'lookup' => $case->canLookup(),
        ], [self::Dni, self::Ruc, self::ForeignerCard, self::Passport, self::Other]);
    }
}
