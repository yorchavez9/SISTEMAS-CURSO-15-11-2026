# SISTEMAS-CURSO-15-11-2026

Sistema integral de ventas con facturación electrónica SUNAT (Perú): punto de venta, caja, inventario, clientes, comprobantes electrónicos (facturas, boletas, notas, guías, bajas y resúmenes), reportes y panel. Multiempresa.

**Stack:** Laravel 13 · React 19 + Inertia · TypeScript · Tailwind 4 · shadcn/ui · MySQL.

## Requisitos

- PHP 8.3 (extensiones `bcmath`, `intl`, `mbstring`, `pdo_mysql`, `zip`, `gd`)
- Composer y Node.js
- MySQL 8 (por ejemplo, el de Laragon o XAMPP)

## Configuración de la base de datos

1. **Crea la base de datos** vacía en MySQL (con `utf8mb4` para tildes, ñ y símbolos):

    ```sql
    CREATE DATABASE db_sistema_ventas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    ```

2. **Copia el archivo de ejemplo** y abre `.env`:

    ```bash
    cp .env.example .env
    ```

3. **Ajusta la conexión** en `.env` (estos son los valores de `.env.example`):

    ```dotenv
    DB_CONNECTION=mysql
    DB_HOST=127.0.0.1
    DB_PORT=3306
    DB_DATABASE=db_sistema_ventas
    DB_USERNAME=root
    DB_PASSWORD=
    ```

    | Variable        | Qué es                                | Valor habitual                                        |
    | --------------- | ------------------------------------- | ----------------------------------------------------- |
    | `DB_CONNECTION` | Motor de base de datos                | `mysql`                                               |
    | `DB_HOST`       | Servidor de MySQL                     | `127.0.0.1` (en la misma PC)                          |
    | `DB_PORT`       | Puerto de MySQL                       | `3306`                                                |
    | `DB_DATABASE`   | Nombre de la base creada en el paso 1 | `db_sistema_ventas`                                   |
    | `DB_USERNAME`   | Usuario de MySQL                      | `root` en Laragon/XAMPP                               |
    | `DB_PASSWORD`   | Contraseña de ese usuario             | vacía en Laragon/XAMPP; **obligatoria en producción** |

    Las sesiones, la cola de trabajos y la caché también se guardan en esta base (`SESSION_DRIVER`, `QUEUE_CONNECTION` y `CACHE_STORE` en `database`); sus tablas las crean las migraciones.

4. **Comprueba la conexión** y crea las tablas:

    ```bash
    php artisan db:show          # muestra la base conectada; si falla, revisa los datos del paso 3
    php artisan migrate --seed   # crea las tablas y los datos iniciales
    ```

    Errores comunes:
    - `Access denied for user`: usuario o contraseña incorrectos.
    - `Unknown database`: la base del paso 1 no existe o el nombre no coincide.
    - `Connection refused`: MySQL no está iniciado o el puerto es otro.

> El archivo `.env` contiene claves y contraseñas: **nunca lo subas al repositorio** (ya está en `.gitignore`).

## Puesta en marcha (desarrollo)

```bash
composer install
npm install
php artisan key:generate   # después de crear el .env (paso 2)
php artisan migrate --seed
php artisan dev            # servidor, cola, programador de tareas y Vite
```

Las credenciales de la API de facturación se ingresan por empresa desde **Configuración › Integración** (nunca en `.env`).

## Documentación

- `docs/analisis/`: análisis y diseño.
- `docs/avance.md`: avance por fase y decisiones.
- `docs/despliegue.md`: guía de producción.
