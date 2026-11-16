<?php

namespace App\Integrations\SunatApi\Exceptions;

/**
 * Timeout, error de red o 5xx. Para operaciones de emisión es un resultado
 * INCIERTO: no se debe reintentar un POST a ciegas (docs/analisis/11 §2).
 */
class ApiUnavailableException extends SunatApiException {}
