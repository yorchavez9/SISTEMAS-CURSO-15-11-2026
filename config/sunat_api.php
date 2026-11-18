<?php

/*
| Infraestructura de la integración con la API SUNAT.
|
| Aquí NO van credenciales: cada empresa registra su API KEY y API SECRET
| desde Configuración › Integración API (docs/analisis/05).
*/

return [

    // URL base que se propone al configurar una empresa nueva.
    'default_base_url' => env('SUNAT_API_DEFAULT_URL', 'https://sunat.kodevo.es/api/v1'),

    /*
    | La URL base es libre por empresa (cualquier HTTPS público); nunca se
    | acepta la red interna (protección SSRF, docs/analisis/11 §1).
    | Opcional: lista de hosts separada por comas para restringir aún más.
    | Vacío = cualquier host público.
    */
    'allowed_hosts' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SUNAT_API_ALLOWED_HOSTS', '')),
    ))),

    'timeouts' => [
        'connect' => 5,
        'request' => 30,
        // Archivos generados por la API (Registro de Ventas, ZIP contable).
        'download' => 300,
    ],

    /*
    | Simulador sin conexión (solo para desarrollo). Responde en
    | https://sunat-simulador.test/api/v1 sin salir a internet; sirve para
    | probar la interfaz mientras no haya credenciales beta. Las respuestas
    | del simulador son SUPUESTOS hasta verificar la API real (Fase 1).
    */
    'simulator' => [
        'enabled' => (bool) env('SUNAT_API_SIMULATOR', false),
        'base_url' => 'https://sunat-simulador.test/api/v1',
    ],

];
