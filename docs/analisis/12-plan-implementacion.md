# 12 · Plan de implementación por fases

Corresponde a la sección 12 y a los entregables 20, 24 y 25. Cada fase termina con sus criterios de aceptación cumplidos y pruebas verdes. No se empieza una fase sin cerrar sus dependencias.

```mermaid
gantt
  dateFormat  X
  axisFormat  %s
  section Base
  F1 Análisis y verificación API   :f1, 0, 1
  F2 Proyecto                      :f2, after f1, 1
  F3 Seguridad y usuarios          :f3, after f2, 1
  section Núcleo fiscal
  F4 Configuración e integración   :f4, after f3, 2
  section Operación
  F5 Clientes y productos          :f5, after f4, 1
  F6 Inventario                    :f6, after f5, 1
  F7 Ventas y caja                 :f7, after f6, 2
  F8 Facturación electrónica       :f8, after f7, 3
  section Cierre
  F9 Reportes y dashboard          :f9, after f8, 1
  F10 Pruebas integrales           :f10, after f9, 1
  F11 Optimización y despliegue    :f11, after f10, 1
```

(Las unidades son relativas: indican la proporción de esfuerzo, no semanas.)

---

## Fase 1 · Análisis funcional y técnico
- **Objetivo:** cerrar los vacíos de la API antes de escribir la integración.
- **Funcionalidades:** ninguna para el usuario.
- **Tareas:** ✅ análisis de la colección (este documento). ⏳ Pendiente: pedir la documentación `documentacion/*.md` al proveedor; con una empresa beta, ejecutar P-RESP-1, P-IDEM-1, P-CORR-1, P-ERR-1, P-WH-1, P-PDF-1 y P-EMP-1 (11 §3); guardar los fixtures; decidir el modo de numeración (A/B/C); resolver las inconsistencias I-1…I-19.
- **Archivos:** `docs/analisis/*`, `tests/Fixtures/SunatApi/*.json`, `docs/decisiones/ADR-001-numeracion.md`.
- **Endpoints:** todos los ✅ en beta.
- **Criterios de aceptación:** cada ruta ✅ tiene al menos un fixture de éxito y otro de error; el ADR de numeración está aprobado.
- **Resultado:** contrato de la API conocido y versionado.

## Fase 2 · Configuración del proyecto
- **Objetivo:** esqueleto listo para crecer por módulos.
- **Tareas:** `laravel new` con el starter kit de React (TypeScript, shadcn/ui, Tailwind 4, Inertia 2); MySQL en Laragon; `APP_TIMEZONE=America/Lima`, `locale=es`; paquetes (spatie/permission, activitylog, brick/math, openspout, dompdf); cola `database`; Pest; ESLint, Prettier y Pint; estructura de carpetas (06 §3); tokens del sistema de diseño (06 §6.2); componentes base `PageHeader`, `EmptyState`, `DataTable`, `Money`, `StatusBadge`, `Can`; layouts (app, settings, pos); CI (pint, phpstan nivel 6, pest, tsc, eslint, build).
- **Componentes shadcn:** sidebar, breadcrumb, button, input, label, select, card, badge, table, dialog, alert-dialog, sheet, dropdown-menu, tabs, tooltip, sonner, skeleton, alert, separator, command, popover, calendar, checkbox, switch, radio-group, textarea, progress, accordion, collapsible, scroll-area, toggle-group, drawer, avatar, pagination, chart.
- **Dependencias:** F1 (puede avanzar en paralelo).
- **Criterios de aceptación:** `composer test` y `npm run build` en verde; inicio de sesión del starter kit funcionando; Sidebar con navegación vacía y modo claro/oscuro.
- **Resultado:** base técnica uniforme.

## Fase 3 · Seguridad y usuarios
- **Objetivo:** multiempresa y control de acceso desde el inicio.
- **Tareas:** migraciones companies (mínima), company_user, establishment_user; `CompanyContext`, `BelongsToCompany`, `EnsureCompanyContext`; Spatie con teams; seeder de roles y permisos (04 §5.9); Policies base; props compartidas `auth.permissions`, `useCan`, `<Can>`; usuarios (CRUD), roles y permisos (matriz), selector de empresa, activity log y pantalla de actividad.
- **Tablas:** users (columnas extra), company_user, establishment_user, roles/permissions*, activity_log.
- **Pantallas:** 1, 16, 17.
- **Criterios de aceptación:** pruebas de aislamiento paramétricas en verde; un vendedor no ve Configuración ni puede llamar a sus rutas (403); quedan auditados el inicio de sesión y los cambios de rol.

## Fase 4 · Configuración de empresa e integración API (crítica)
- **Objetivo:** el cliente configura todo desde la UI y el sistema queda «listo para facturar».
- **Tareas:** migraciones companies (completa), company_settings, api_integrations, establishments, document_series, certificates, api_sync_logs, api_sync_changes, api_connection_logs, webhook_events, ubigeos; `Integrations/SunatApi` (cliente, factory, recursos, excepciones, redactor); IntegrationCredentialService (validar, guardar, rotar, recuperar); ConfigurationSyncService (diferencias y aplicación); EstablishmentService y DocumentSeriesService (CRUD a través de la API); CertificateService (proxy en streaming); CompanyReadinessService; `BillingContext`; DocumentNumberingService (según el ADR); jobs `ValidateIntegrationJob` y `SyncCompanyConfigurationJob`; webhook receptor (registra y re-consulta); siembra de ubigeo.
- **Endpoints:** #1–#3, #5–#9, #11–#24, #33–#39, #45, #199, #312–#314, #347.
- **Pantallas:** 18–24 (Configuración con 7 pestañas).
- **Componentes:** Tabs, Card, Input, Label, Button, Badge, Dialog, AlertDialog, Table, Skeleton, Alert, Sonner, Tooltip, Select, Checkbox, Accordion, Progress, Combobox.
- **Dependencias:** F1 (fixtures), F3.
- **Criterios de aceptación:** los flujos F1–F9 (08) pasan de punta a punta en beta; ninguna prop ni log contiene secretos (prueba automática); la sincronización nunca aplica sin confirmar; el checklist muestra «listo» solo cuando se cumplen las 6 condiciones; la rotación de credenciales no rompe jobs encolados (prueba).
- **Resultado:** configuración centralizada, consumible por `BillingContext`.

## Fase 5 · Clientes y productos
- **Tareas:** customers, customer_addresses, customer_lookups (DocumentLookupService con #32); categories, units (siembra cat. 03), products, product_barcodes, product_images, price_lists, product_prices; Combobox de código SUNAT (#315–#321); Data Tables y formularios.
- **Pantallas:** 3, 4, 5.
- **Criterios de aceptación:** consulta DNI/RUC con revisión; validación del dígito verificador del RUC; unicidades; eliminación lógica.

## Fase 6 · Inventario
- **Tareas:** warehouses (uno por sucursal creado en F4), product_stocks, stock_movements (kardex inmutable con costo promedio), ajustes (con aprobación), transferencias, alertas de stock mínimo (evento + notificación), `InventoryService` con bloqueos.
- **Pantallas:** 11, 12, 13.
- **Criterios de aceptación:** invariante kardex = stock; prueba de concurrencia de stock; transferencias atómicas.

## Fase 7 · Ventas y caja
- **Tareas:** cash_registers, cash_sessions, cash_movements, cash_counts; payment_methods (siembra); sales, sale_items, payments, sale_installments; `SaleCalculator` (brick/math) con golden files de Postman; `ConfirmSaleAction` (transacción completa); POS (pantalla 6) con atajos; historial (7); caja (14); cuentas por cobrar; cotizaciones locales.
- **Criterios de aceptación:** los totales del calculador coinciden con los fixtures de la API en el 100 % de los casos; doble clic no duplica la venta; no se puede vender sin caja; el cierre calcula las diferencias.
- **Nota:** en esta fase la venta crea `electronic_documents(por_emitir)`, pero el job de emisión queda deshabilitado detrás de la marca `billing.enabled`.

## Fase 8 · Integración de facturación electrónica
- **Tareas:** payload builders (factura, boleta, NC, ND, guía) con prueba snapshot frente a los ejemplos de Postman; `IssueElectronicDocumentJob`, `PollDocumentStatusJob`, `ReconcileDocumentsJob`, `DownloadDocumentFilesJob`, `SendDailySummaryJob`, `PollTicketStatusJob`, `ProcessSunatWebhookJob`; máquina de estados; bandeja de rechazados con PUT; asistentes de NC, ND y anulación (RA, RC y NC 01); guías GRR (desde venta y transferencia); descargas y almacenamiento; consultar-cpe y consultar-cdr; pausa por `sunat/estado`; alertas de plazos.
- **Endpoints:** #46–#83 (excepto masivo), #85–#183, #199–#205.
- **Pantallas:** 8, 9, 10 y el resultado del POS.
- **Criterios de aceptación:** los flujos F13–F23 en beta funcionan de punta a punta; prueba de caos (timeouts simulados) sin duplicados; PDF, XML y CDR guardados con sha256; RC y RA con estado por ticket; las anulaciones revierten stock y caja solo al ser aceptadas.

## Fase 9 · Reportes y dashboard
- **Tareas:** DashboardQueryService (caché), KPIs, gráficos (Chart), alertas; reportes locales (ventas, productos, clientes, inventario, caja y comprobantes) con exportación a Excel y PDF en cola (`report_exports`); Registro de Ventas SUNAT (#217, #224, #225) y ZIP contable (#205); widget de estado fiscal (#208).
- **Pantallas:** 2, 15.
- **Criterios de aceptación:** los KPIs cuadran con las consultas de control; exportaciones de 50 000 filas sin agotar la memoria (streaming).

## Fase 10 · Pruebas integrales
- **Tareas:** completar la matriz de 11 §3; pruebas de concurrencia en MySQL real; pruebas de seguridad (props, logs, aislamiento, CSRF, subidas); E2E del POS; ensayo de recuperación (borrar archivos locales y re-descargarlos; reconciliar desde la API).
- **Criterios de aceptación:** cobertura ≥ 80 % en Domain e Integrations; cero hallazgos críticos.

## Fase 11 · Optimización y despliegue
- **Tareas:** índices revisados con `EXPLAIN` sobre las consultas del dashboard y los listados; caché de configuración y rutas; Redis + Horizon; supervisor; cron del scheduler; HTTPS; cabeceras de seguridad (CSP, HSTS); respaldos automáticos (BD + disco privado) con prueba de restauración; monitoreo (logs centralizados, alertas de jobs fallidos, health propio que incluye `/api/health` de la API); entornos staging (API beta) y producción (API producción); procedimiento de rotación de `APP_KEY`.
- **Criterios de aceptación:** p95 < 300 ms en las páginas de listado con 100 000 ventas; checklist de producción completo; restauración probada.

---

## Recomendaciones

1. **Ejecutar la Fase 1 antes que nada:** sin ejemplos de respuesta, codificar el mapeo sería adivinar. Es la recomendación de mayor impacto.
2. **Venta desacoplada de la emisión:** el POS nunca espera a SUNAT; la emisión es asíncrona y observable.
3. **Una sola vía por operación:** usar `/enviar` (no `/reenviar`), `/api/v1` (no los alias) y un único cliente HTTP.
4. **Maestros locales:** clientes, productos, cotizaciones y notas de venta viven en MySQL; a la API solo va lo fiscal.
5. **IGV desde la API:** `tasa_igv_vigente` es la única fuente de la tasa.
6. **Series exclusivas para el POS** si se elige el modo B.
7. **Pedir al proveedor de la API** (el propio usuario) que documente: la cabecera de idempotencia, el webhook (eventos, payload y firma), los códigos HTTP, los nombres de los campos de respuesta, y que unifique `format` y `por_pagina`.
8. **Alcance del MVP:** F1–F8 con factura, boleta, NC, ND, RC, RA y GRR. GRT, SIRE, retenciones, percepciones, liquidaciones, emisión masiva y detracción/ISC quedan para después.

## Orden recomendado de desarrollo

1. F1 verificación de la API (fixtures y ADR de numeración)
2. F2 proyecto base + sistema de diseño
3. F3 multiempresa, usuarios y permisos
4. F4 configuración e integración (integración → empresa → sucursales → series → certificados → sincronización → estado)
5. F5 clientes → productos
6. F6 almacenes → stock → kardex → ajustes → transferencias
7. F7 caja → calculador → POS → historial de ventas → cuentas por cobrar
8. F8 emisión de factura y boleta → estados y descargas → rechazos → NC/ND → RC → RA → guías
9. F9 dashboard → reportes → exportaciones
10. F10 pruebas integrales
11. F11 producción
