<?php

return [

    /*
    | Cabeceras de seguridad (docs/analisis/11 §1). CSP: `enforce` bloquea,
    | `report-only` solo informa en la consola del navegador (útil al
    | estrenar en un entorno nuevo), `off` la desactiva.
    */

    'csp' => env('SECURITY_CSP', 'enforce'),

    // Solo se envía por HTTPS. 1 año; subir a preload solo tras confirmarlo.
    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),

];
