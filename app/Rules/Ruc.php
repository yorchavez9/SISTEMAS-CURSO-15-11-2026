<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * RUC peruano: 11 dígitos, prefijo de contribuyente válido y dígito
 * verificador (módulo 11 con pesos 5,4,3,2,7,6,5,4,3,2).
 */
class Ruc implements ValidationRule
{
    private const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    private const PREFIXES = ['10', '15', '16', '17', '20'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('El :attribute no es un RUC válido.');
        }
    }

    public static function isValid(string $ruc): bool
    {
        if (preg_match('/^\d{11}$/', $ruc) !== 1) {
            return false;
        }

        if (! in_array(substr($ruc, 0, 2), self::PREFIXES, true)) {
            return false;
        }

        return self::checkDigit(substr($ruc, 0, 10)) === (int) $ruc[10];
    }

    public static function checkDigit(string $firstTen): int
    {
        $sum = 0;

        foreach (self::WEIGHTS as $index => $weight) {
            $sum += (int) $firstTen[$index] * $weight;
        }

        return (11 - ($sum % 11)) % 10;
    }

    /**
     * Genera un RUC válido aleatorio (solo para fábricas y pruebas).
     */
    public static function generate(string $prefix = '20'): string
    {
        $body = $prefix.str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);

        return $body.self::checkDigit($body);
    }
}
