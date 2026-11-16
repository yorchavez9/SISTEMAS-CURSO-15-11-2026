<?php

namespace App\Domain\Company\Enums;

enum IntegrationStatus: string
{
    case NotValidated = 'sin_validar';
    case Connected = 'conectada';
    case InvalidCredentials = 'credenciales_invalidas';
    case ConnectionError = 'error_conexion';

    public function label(): string
    {
        return match ($this) {
            self::NotValidated => 'Sin validar',
            self::Connected => 'Conectada',
            self::InvalidCredentials => 'Credenciales inválidas',
            self::ConnectionError => 'Error de conexión',
        };
    }
}
