<?php

namespace App\Domain\Company\Exceptions;

use RuntimeException;

/**
 * Se lanzó una operación de datos de empresa sin empresa activa. Es un error
 * de programación (falta el middleware o CompanyContext::run en un job), no
 * un error del usuario.
 */
class MissingCompanyContextException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('No hay una empresa activa en el contexto actual.');
    }
}
