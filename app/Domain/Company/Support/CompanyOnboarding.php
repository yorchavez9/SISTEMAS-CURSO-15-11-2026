<?php

namespace App\Domain\Company\Support;

use App\Domain\Company\Models\Company;
use App\Models\User;

/**
 * Reglas para crear empresas desde la interfaz.
 *
 * - Primera instalación (no existe ninguna empresa): el primer usuario crea
 *   la suya y queda como Administrador.
 * - Después, solo si `ventas.allow_public_registration` está activo
 *   (instalaciones multiempresa tipo SaaS). Si no, los usuarios nuevos los
 *   crea un administrador desde Administración › Usuarios.
 */
final class CompanyOnboarding
{
    public static function registrationOpen(): bool
    {
        return config('ventas.allow_public_registration') === true
            || ! User::query()->exists();
    }

    public static function allowedFor(User $user): bool
    {
        if (CompanyContext::accessibleCompanies($user)->exists()) {
            return false;
        }

        if ($user->companies()->exists()) {
            // Pertenece a empresas pero sin acceso activo: lo desactivaron.
            return false;
        }

        return config('ventas.allow_public_registration') === true
            || ! Company::query()->exists();
    }
}
