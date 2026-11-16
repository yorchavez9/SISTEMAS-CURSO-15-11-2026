<?php

/*
| Configuración de infraestructura del sistema de ventas.
|
| Aquí NO van credenciales ni datos de clientes: la integración con la API
| SUNAT, la empresa, las sucursales y las series se configuran por empresa
| desde la interfaz y se guardan en MySQL (docs/analisis/05 §1).
*/

return [

    /*
    | Registro público de usuarios y creación de empresas desde la interfaz.
    | Con `false` (por defecto) solo puede registrarse el primer usuario de la
    | instalación; el resto los crea un administrador.
    */
    'allow_public_registration' => (bool) env('ALLOW_PUBLIC_REGISTRATION', false),

];
