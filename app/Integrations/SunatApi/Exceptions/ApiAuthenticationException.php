<?php

namespace App\Integrations\SunatApi\Exceptions;

/** 401: credenciales ausentes o inválidas (verificado en vivo). */
class ApiAuthenticationException extends SunatApiException {}
