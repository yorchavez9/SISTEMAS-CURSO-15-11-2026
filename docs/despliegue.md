# Despliegue en producción

Guía y lista de verificación de la Fase 11. Asume un servidor Linux con Nginx, PHP-FPM 8.3 y MySQL 8; las mismas piezas aplican en Windows (IIS o Apache + NSSM para los servicios).

## 1. Requisitos

- PHP 8.3 con extensiones `bcmath`, `ctype`, `curl`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `zip` y **OPcache activado**. Sin OPcache cada petición recompila el framework: en las mediciones fue el factor más grande, con un piso de ~440 ms sin OPcache frente a ~130 ms con él.
- MySQL 8 con `utf8mb4` e InnoDB.
- Node 22 solo para compilar (`npm ci && npm run build`); no hace falta en ejecución.
- `mysqldump` y `mysql` en el servidor (respaldos).

`php.ini` de producción:

```ini
opcache.enable=1
opcache.memory_consumption=256
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0   ; tras cada despliegue: php artisan optimize + recargar PHP-FPM
expose_php=Off
upload_max_filesize=4M
post_max_size=8M
```

## 2. Variables de entorno (`.env`)

| Variable | Producción | Por qué |
|---|---|---|
| `APP_ENV` | `production` | Desactiva herramientas de desarrollo; el DemoSeeder se niega a correr |
| `APP_DEBUG` | `false` | Nunca mostrar trazas ni configuración |
| `APP_URL` | `https://…` | Enlaces, webhook y cookies seguras |
| `APP_KEY` | generada una vez | Cifra los API SECRET: **guardarla aparte del respaldo** (ver §7) |
| `SESSION_SECURE_COOKIE` | `true` | Cookie de sesión solo por HTTPS |
| `SESSION_ENCRYPT` | `true` | Sesión cifrada en la base |
| `LOG_LEVEL` | `warning` | Los logs no llevan secretos (probado en la Fase 10), pero menos volumen |
| `SUNAT_API_SIMULATOR` | `false` | **Obligatorio.** El simulador solo existe para desarrollo |
| `SUNAT_API_ALLOWED_HOSTS` | `sunat.kodevo.es` | Lista blanca anti-SSRF de la URL base |
| `QUEUE_CONNECTION` | `database` (o `redis`) | Emisión, consultas y reportes en cola |
| `CACHE_STORE` | `database` (o `redis`) | **No usar `file` con varios servidores** |
| `SECURITY_CSP` | `enforce` | Usar `report-only` la primera semana en un entorno nuevo |
| `HEALTH_TOKEN` | aleatorio largo | Activa `/salud` para el monitoreo |
| `BACKUP_PATH` / `BACKUP_COPY_TO` | disco local / **otro servidor** | Un respaldo en el mismo equipo no protege de su pérdida |
| `BACKUP_RETENTION_DAYS` | `30` | |
| `INERTIA_SSR_ENABLED` | `false` | No se usa SSR |
| `ALLOW_PUBLIC_REGISTRATION` | `false` | Las empresas las crea el administrador |

## 3. Despliegue (cada versión)

```bash
php artisan down --retry=30
git pull                         # o copiar la versión
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize             # config, rutas, eventos y vistas en caché
php artisan queue:restart        # los workers toman el código nuevo
sudo systemctl reload php8.3-fpm # OPcache con validate_timestamps=0
php artisan up
```

## 4. Servicios

**Worker de la cola** (Supervisor; en Windows, NSSM):

```ini
[program:ventas-worker]
command=php /var/www/ventas/artisan queue:work --sleep=3 --tries=1 --max-time=3600 --timeout=900
numprocs=2
autostart=true
autorestart=true
user=www-data
stopwaitsecs=910
stdout_logfile=/var/log/ventas-worker.log
```

`--timeout=900` cubre las exportaciones grandes. Los trabajos de emisión tienen `tries=1` a propósito: nunca se reintenta a ciegas un POST a la API (docs/analisis/11 §2).

**Programador** (cron del usuario del sitio):

```cron
* * * * * cd /var/www/ventas && php artisan schedule:run >> /dev/null 2>&1
```

Tareas programadas (`php artisan schedule:list`):

| Tarea | Frecuencia |
|---|---|
| `billing:track` | cada minuto |
| latido del programador | cada minuto (lo vigila `/salud`) |
| `billing:daily-summary` | cada 15 min (respeta la hora configurada) |
| `backup:run` | 01:30 |
| `billing:recover-files` | 02:30 |
| `inventory:verify` | 02:45 |
| `reports:prune` | 03:00 |
| `backup:verify` | domingos 04:00 |

**Redis + Horizon** (opcional): con varios workers o mucho volumen, `QUEUE_CONNECTION=redis` y `CACHE_STORE=redis`. El sistema funciona con `database`, que es lo probado.

## 5. Nginx (HTTPS)

```nginx
server {
    listen 443 ssl http2;
    server_name ventas.ejemplo.pe;
    root /var/www/ventas/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/ventas.ejemplo.pe/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/ventas.ejemplo.pe/privkey.pem;

    client_max_body_size 8m;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 60s;
    }
    location ~ /\.(?!well-known) { deny all; }
    location ~* \.(js|css|woff2|png|svg|ico)$ { expires 1y; add_header Cache-Control "public, immutable"; try_files $uri =404; }
}
server { listen 80; server_name ventas.ejemplo.pe; return 301 https://$host$request_uri; }
```

Las cabeceras de seguridad (CSP con nonce, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, y HSTS solo por HTTPS) las pone la aplicación (`SecurityHeaders`); no hace falta duplicarlas en Nginx. Detrás de un balanceador, configurar `trustProxies` para que `isSecure()` detecte HTTPS.

Permisos: `storage/` y `bootstrap/cache/` escribibles por el usuario de PHP; el resto, solo lectura. `storage/app/private` (XML, CDR y PDF fiscales) **nunca** debe quedar bajo `public/`.

## 6. Monitoreo

- `GET /salud` con la cabecera `X-Health-Token` (configurar en UptimeRobot, Zabbix o similar). Devuelve 503 si fallan la base, la caché, el almacenamiento, la cola (trabajos esperando más de `HEALTH_QUEUE_MAX_AGE` segundos) o el programador (sin latido en 3 minutos). La API SUNAT se informa pero no es crítica: si cae, se sigue vendiendo.
- Alertar si `inventory:verify` o `billing:recover-files` terminan con error (código de salida ≠ 0). Con cron: `|| curl …` al canal de alertas.
- Trabajos fallidos: `php artisan queue:failed` (también se cuentan en `/salud`).
- Logs: `storage/logs/laravel.log` (rotación diaria: `LOG_STACK=daily`).

## 7. Respaldos y restauración

- `php artisan backup:run`: volcado de MySQL (`--single-transaction`, sin bloquear las ventas, comprimido) + ZIP del disco privado + manifiesto con sha256 y filas por tabla. La contraseña de MySQL se pasa por variable de entorno, no en la línea de comandos. Con `BACKUP_COPY_TO` se copia a otro destino.
- `php artisan backup:verify [carpeta]`: comprueba los hashes, restaura en una base temporal, compara el conteo de filas de cada tabla, lee cada archivo del ZIP y borra la base temporal. Programado los domingos; ejecutarlo a mano después de cada cambio de infraestructura.
- **`APP_KEY` va aparte del respaldo** (gestor de secretos). Sin ella, los API SECRET restaurados no se pueden descifrar y hay que volver a ingresarlos.
- Restaurar de verdad: `gunzip -c database.sql.gz | mysql <base>`, descomprimir `private.zip` en `storage/app/private`, `php artisan optimize` y `php artisan billing:recover-files` (repone desde la API cualquier archivo que falte).

## 8. Rotación de `APP_KEY`

1. Copiar la clave actual a `APP_PREVIOUS_KEYS` y generar una nueva en `APP_KEY` (`php artisan key:generate --show`).
2. `php artisan optimize` (o `config:clear`) y recargar PHP-FPM.
3. `php artisan security:reencrypt`: vuelve a cifrar la API KEY y el API SECRET de cada empresa con la clave nueva.
4. Cerrar las sesiones (se invalidan solas con la clave nueva) y, tras confirmar, quitar la clave de `APP_PREVIOUS_KEYS`.

## 9. Entornos

| Entorno | API | Datos |
|---|---|---|
| Desarrollo | Simulador (`SUNAT_API_SIMULATOR=true`) | DemoSeeder |
| Staging | API **beta** del proveedor (Fase 1) | Copia anonimizada o empresa de prueba |
| Producción | API de producción | Reales |

Las credenciales de la API son por empresa y se cargan desde la interfaz (Configuración › Integración), nunca en `.env`.

## 10. Lista de verificación antes de abrir

- [ ] `APP_DEBUG=false`, `SUNAT_API_SIMULATOR=false`, `SESSION_SECURE_COOKIE=true`
- [ ] HTTPS con redirección y HSTS visible en las respuestas
- [ ] OPcache activo (`php -i | grep opcache.enable`)
- [ ] `php artisan optimize` sin errores
- [ ] Worker y cron corriendo; `/salud` responde 200
- [ ] `backup:run` + `backup:verify` en verde, y copia fuera del servidor
- [ ] `APP_KEY` guardada en el gestor de secretos
- [ ] Validación con la API beta completada (Fase 1)
- [ ] Usuario administrador con 2FA
