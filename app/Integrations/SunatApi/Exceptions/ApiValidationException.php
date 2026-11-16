<?php

namespace App\Integrations\SunatApi\Exceptions;

/** 422 (o `errores` en el envelope): datos rechazados por la API. */
class ApiValidationException extends SunatApiException {}
