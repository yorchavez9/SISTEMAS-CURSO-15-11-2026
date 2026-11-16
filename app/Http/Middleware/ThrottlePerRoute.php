<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * `throttle:N,M` de Laravel cuenta por usuario con una sola clave para todas
 * las rutas: buscar en el POS consumía el cupo de anular, y consultar un
 * reporte el de exportar. Aquí, si la ruta no da prefijo, el contador es
 * propio de cada ruta (su nombre). Los limitadores con nombre
 * (`throttle:login`) no cambian.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = ''): Response
    {
        // Limitador con nombre o prefijo explícito: comportamiento original
        // (el padre detecta los nombrados por la cantidad de argumentos).
        if (! is_numeric($maxAttempts) || $prefix !== '') {
            return parent::handle(...func_get_args());
        }

        $prefix = ($request->route()?->getName() ?? $request->method().':'.$request->path()).'|';

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }
}
