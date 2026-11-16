<?php

namespace App\Integrations\SunatApi\Exceptions;

use RuntimeException;

/**
 * Error al comunicarse con la API SUNAT. El mensaje es apto para mostrar al
 * usuario: nunca contiene credenciales.
 */
class SunatApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $errors  detalle de validación de la API
     */
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly array $errors = [],
        public readonly string $errorCode = 'error_api',
    ) {
        parent::__construct($message);
    }
}
