# SISTEMAS-CURSO-15-11-2026

Sistema integral de ventas con facturación electrónica SUNAT (Perú): punto de venta, caja, inventario, clientes, comprobantes electrónicos (facturas, boletas, notas, guías, bajas y resúmenes), reportes y panel. Multiempresa.

**Stack:** Laravel 13 · React 19 + Inertia · TypeScript · Tailwind 4 · shadcn/ui · MySQL.

## Puesta en marcha (desarrollo)

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan dev        # servidor, cola, programador de tareas y Vite
```

Las credenciales de la API de facturación se ingresan por empresa desde **Configuración › Integración** (nunca en `.env`).

## Documentación

- `docs/analisis/`: análisis y diseño.
- `docs/avance.md`: avance por fase y decisiones.
- `docs/despliegue.md`: guía de producción.
