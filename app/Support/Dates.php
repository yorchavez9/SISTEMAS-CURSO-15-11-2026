<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Fechas que llegan por la URL (filtros). `YYYY-MM-DD` y además una fecha
 * real del calendario: «2026-13-45» o «2026-02-30» se ignoran en vez de
 * provocar un error 500 o llegar a SQL.
 */
final class Dates
{
    public static function strict(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }

        if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3])?->startOfDay();
    }

    public static function strictString(mixed $value): ?string
    {
        return self::strict($value)?->toDateString();
    }
}
