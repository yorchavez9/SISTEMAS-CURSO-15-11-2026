<?php

return [

    /*
    | Respaldos (docs/analisis/11 §1): volcado de MySQL + disco privado (XML,
    | CDR y PDF son prueba fiscal: SUNAT exige conservarlos). En producción,
    | `copy_to` debe apuntar a otro disco o servidor (no al mismo equipo).
    */

    'path' => env('BACKUP_PATH') ?: storage_path('app/backups'),

    'copy_to' => env('BACKUP_COPY_TO'),

    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),

    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),

    'mysql' => env('BACKUP_MYSQL', 'mysql'),

    'timeout' => (int) env('BACKUP_TIMEOUT', 3600),

];
