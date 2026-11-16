# 06 · Arquitectura técnica, estructura de carpetas y frontend

Corresponde a las secciones 7 y 8 y a los entregables 7, 8, 11 y 18.

## 1. Pila tecnológica

| Capa | Elección | Motivo |
|---|---|---|
| Backend | Laravel (última versión estable al iniciar la Fase 2) sobre PHP 8.3 o superior | Exigido |
| Frontend | **Starter kit oficial de Laravel para React**: Inertia 2 + React 19 + TypeScript + Tailwind CSS 4 + **shadcn/ui** | Ya integra shadcn/ui, el sidebar y la autenticación; evita montar la base a mano |
| BD | MySQL 8 (InnoDB, `utf8mb4`), zona horaria de la aplicación `America/Lima` | Exigido; `SELECT … FOR UPDATE` y transacciones |
| Colas | Driver `database` en desarrollo (Laragon); **Redis + Horizon** en producción | Emisión asíncrona, reintentos y backoff |
| Planificador | `schedule:work` / cron | Seguimiento de estados, RC diario, sincronización, alertas |
| Permisos | `spatie/laravel-permission` (modo *teams* = empresa) | Roles por empresa |
| Auditoría | `spatie/laravel-activitylog` | Historial de actividad |
| Decimales | `brick/math` | Cálculo tributario exacto |
| Excel | `openspout/openspout` (o `maatwebsite/excel`) | Exportaciones por streaming |
| PDF de reportes | `barryvdh/laravel-dompdf` | Reportes internos (los comprobantes los genera la API) |
| Tablas | `@tanstack/react-table` (patrón *Data Table* de shadcn) | Paginación del lado del servidor |
| Gráficos | Componente **Chart** de shadcn (Recharts) | Estándar de shadcn |
| Rutas en TS | `laravel/wayfinder` (incluido en el starter kit) o Ziggy | Rutas tipadas |
| Pruebas | Pest + `Http::fake()` con fixtures; Vitest para el calculador de la UI | — |

No se agrega ninguna otra biblioteca de componentes de UI. Los íconos son `lucide-react`, que ya trae shadcn.

## 2. Arquitectura general

```mermaid
flowchart LR
  subgraph Navegador
    R[React + Inertia<br/>shadcn/ui]
  end
  subgraph Laravel["Laravel (monolito modular)"]
    MW[Middleware<br/>auth · company context · permisos · CSRF]
    C[Controllers delgados]
    FR[Form Requests]
    P[Policies]
    S[Services / Actions<br/>dominio]
    M[Eloquent Models<br/>+ BelongsToCompany]
    J[Jobs / Queue]
    E[Events / Listeners]
    INT[Integrations/SunatApi<br/>cliente HTTP dinámico]
    WH[Webhook controller]
  end
  DB[(MySQL)]
  Q[(Redis / jobs)]
  FS[(Disco privado<br/>XML · CDR · PDF)]
  API[[API SUNAT PRO]]
  SUNAT[[SUNAT]]
  R <-- "Inertia (XHR + props)" --> MW --> C
  C --> FR
  C --> P
  C --> S
  S --> M --> DB
  S --> J --> Q
  J --> INT --> API --> SUNAT
  API -- webhook --> WH --> J
  J --> FS
  S --> E
```

**Monolito modular**: cada módulo es una carpeta de dominio con sus Models, Services, Actions, Policies, Events y Jobs. Los controladores, Form Requests y rutas viven en las carpetas estándar de Laravel, agrupadas por módulo, para no pelear con las convenciones del framework.

## 3. Estructura de carpetas

```text
app/
  Http/
    Controllers/
      Auth/ …                         (starter kit)
      Dashboard/DashboardController.php
      Settings/  IntegrationController, CompanyController, EstablishmentController,
                 DocumentSeriesController, CertificateController, SyncController, ConnectionStatusController
      Catalog/   ProductController, CategoryController, UnitController, PriceListController
      Customers/ CustomerController, CustomerLookupController
      Sales/     PosController, SaleController, PaymentController, QuotationController
      Billing/   ElectronicDocumentController, CreditNoteController, DebitNoteController,
                 DispatchGuideController, DailySummaryController, VoidingController, DocumentFileController
      Inventory/ WarehouseController, StockController, KardexController, AdjustmentController, TransferController
      Cash/      CashRegisterController, CashSessionController, CashMovementController
      Reports/   ReportController, ExportController
      Admin/     UserController, RoleController, ActivityLogController
      Webhooks/  SunatApiWebhookController.php
    Middleware/ EnsureCompanyContext, EnsureCompanyReadyForBilling, HandleInertiaRequests (props compartidas)
    Requests/   {Módulo}/StoreXRequest, UpdateXRequest …
  Domain/                              (lógica de negocio)
    Company/    Models (Company, CompanySetting, ApiIntegration, Establishment, DocumentSeries, Certificate,
                ApiSyncLog, ApiSyncChange, ApiConnectionLog), Services (CompanyConfigurationService,
                IntegrationCredentialService, EstablishmentService, DocumentSeriesService, ConfigurationSyncService,
                CompanyReadinessService, DocumentNumberingService), Support/CompanyContext.php, Concerns/BelongsToCompany.php
    Catalog/    Product, Category, Unit, PriceList, ProductPrice, ProductImage · ProductService
    Customers/  Customer, CustomerAddress, CustomerLookup · CustomerService, DocumentLookupService
    Sales/      Sale, SaleItem, Payment, PaymentMethod, SaleInstallment, Quotation · SalesService,
                SaleCalculator (puro, sin I/O), PaymentService, Actions/ConfirmSaleAction, VoidSaleAction
    Billing/    ElectronicDocument, ElectronicDocumentItem, DocumentResponse, DocumentLog, DocumentFile,
                DailySummary, VoidedCommunication, DispatchGuide · ElectronicDocumentService,
                SunatDispatchService, DocumentStatusService, DocumentFileService, CreditNoteService,
                DailySummaryService, VoidingService, DispatchGuideService, Enums (DocumentType, SunatStatus,
                IgvAffectation, CreditNoteReason, DebitNoteReason, TransferReason…)
    Inventory/  Warehouse, ProductStock, StockMovement, InventoryAdjustment, StockTransfer · InventoryService
    Cash/       CashRegister, CashSession, CashMovement, CashCount · CashRegisterService
    Reports/    DashboardQueryService, SalesReportQuery, InventoryReportQuery, ReportExportService
  Integrations/SunatApi/  (ver 05 §7)
  Jobs/   IssueElectronicDocumentJob, SendDocumentToSunatJob, PollDocumentStatusJob, DownloadDocumentFilesJob,
          SendDailySummaryJob, PollTicketStatusJob, SyncCompanyConfigurationJob, ValidateIntegrationJob,
          ProcessSunatWebhookJob, ReconcileDocumentsJob, GenerateReportJob
  Events/ SaleConfirmed, SaleVoided, ElectronicDocumentAccepted, ElectronicDocumentRejected,
          CredentialsRotated, StockBelowMinimum, CashSessionClosed
  Listeners/ IssueDocumentForSale, ReverseStockOnVoid, NotifyRejection, RecordStockAlert …
  Notifications/ DocumentRejectedNotification, StockAlertNotification, SyncChangesPendingNotification,
                 CertificateExpiringNotification, ReportReadyNotification
  Policies/ (una por modelo raíz)
  Exceptions/ BillingNotReadyException, InsufficientStockException, CashSessionRequiredException …
config/sunat_api.php        (hosts permitidos, timeouts, backoff; SIN credenciales)
database/migrations, seeders (roles, permisos, unidades cat. 03, métodos de pago, ubigeo)
resources/js/
  app.tsx, ssr.tsx
  components/
    ui/          ← componentes shadcn (generados con el CLI, sin editar salvo tokens)
    layout/      app-sidebar.tsx, app-header.tsx, nav-main.tsx, nav-user.tsx, company-switcher.tsx, breadcrumbs.tsx
    forms/       form-field.tsx, money-input.tsx, document-number-input.tsx, ubigeo-combobox.tsx, date-range-picker.tsx
    tables/      data-table.tsx, data-table-toolbar.tsx, data-table-pagination.tsx, column-header.tsx, row-actions.tsx
    modals/      confirm-dialog.tsx, document-lookup-dialog.tsx
    shared/      status-badge.tsx, sunat-status-badge.tsx, empty-state.tsx, page-header.tsx, money.tsx, can.tsx
    dashboard/   kpi-card.tsx, sales-chart.tsx, top-products.tsx, alerts-panel.tsx
    sales/       pos-product-search.tsx, cart.tsx, cart-line.tsx, totals-panel.tsx, payment-dialog.tsx, customer-picker.tsx
    products/    product-form.tsx, price-list-editor.tsx, image-uploader.tsx, sunat-code-combobox.tsx
    customers/   customer-form.tsx, address-list.tsx
    billing/     document-timeline.tsx, document-files.tsx, credit-note-wizard.tsx, void-wizard.tsx, guide-form.tsx
    inventory/   kardex-table.tsx, adjustment-form.tsx, transfer-form.tsx
    cash/        open-session-dialog.tsx, cash-count-form.tsx, close-session-summary.tsx
    settings/    integration-card.tsx, sync-diff-table.tsx, series-form.tsx, establishment-form.tsx
  layouts/       app-layout.tsx, settings-layout.tsx, auth-layout.tsx, pos-layout.tsx (pantalla completa)
  pages/         dashboard.tsx, products/{index,create,edit}.tsx, customers/…, sales/{pos,index,show}.tsx,
                 billing/{index,show,rejected,summaries,voidings,guides}.tsx, inventory/…, cash/…, reports/…,
                 admin/{users,roles,activity}.tsx, settings/{integration,company,establishments,series,
                 certificates,sync,status}.tsx
  hooks/         use-can.ts, use-company.ts, use-money.ts, use-polling.ts, use-debounced-search.ts
  lib/           utils.ts (cn), money.ts, sale-calculator.ts (espejo de visualización), sunat-catalogs.ts
  types/         index.d.ts (PageProps, User, Company, Permission…), billing.ts, sales.ts
```

## 4. Responsabilidad de cada pieza de Laravel

| Pieza | Responsabilidad | Prohibido |
|---|---|---|
| Routes (`web.php` dividido por módulo en `routes/modules/*.php`) | Agrupar por middleware `auth`, `verified`, `company`, `can:` | Lógica |
| Controllers | Autorizar (`$this->authorize`), delegar en un Service o Action, devolver `Inertia::render` o `redirect()->with('success')` | Consultas complejas, llamadas HTTP, cálculos |
| Form Requests | Validación y normalización de entrada; reglas condicionales (factura ⇒ RUC) | Efectos secundarios |
| Models | Relaciones, casts (`encrypted`, `decimal:2`, enums), scopes, `BelongsToCompany`, `SoftDeletes` donde aplica | Llamadas a la API |
| Services / Actions | Casos de uso transaccionales (`DB::transaction`), orquestación y eventos | Conocer Inertia o HTTP de entrada |
| Policies / Gates | Permiso + pertenencia a la empresa + reglas de estado (no anular lo ya anulado) | — |
| Middleware | Contexto de empresa, empresa lista para facturar, props compartidas sin secretos | — |
| Jobs | Toda comunicación con la API que pueda tardar o fallar; `ShouldBeUnique` por documento; `WithoutOverlapping` por empresa cuando corresponde | Leer credenciales al despachar |
| Events / Listeners | Desacoplar (venta confirmada → emitir comprobante, mover stock, caja) | — |
| Notifications | Base de datos (campana en el header) + correo opcional | — |
| Exceptions | Excepciones de dominio con mensajes para el usuario; el handler las traduce a `back()->withErrors()` o toasts | Exponer trazas o secretos |
| API Resources / DTO de props | Dar forma a las props de Inertia (solo los campos necesarios) | Serializar modelos completos (riesgo de filtrar campos) |
| Integrations | Cliente HTTP por empresa, builders de payload, mapeo de respuestas | Lógica de negocio |

## 5. Arquitectura de la emisión (asíncrona e idempotente)

```mermaid
stateDiagram-v2
  [*] --> por_emitir: venta confirmada (transacción)
  por_emitir --> enviando: IssueElectronicDocumentJob toma el lock
  enviando --> registrado_api: 2xx (api_id guardado)
  enviando --> error_validacion: 422 (errores → corregir)
  enviando --> incierto: timeout / 5xx tras el envío
  incierto --> registrado_api: reconciliación encuentra el documento
  incierto --> por_emitir: reconciliación confirma que no existe
  incierto --> requiere_revision: ambiguo
  registrado_api --> pendiente_sunat: sunat_status pendiente/enviado
  pendiente_sunat --> aceptado: polling / webhook
  pendiente_sunat --> rechazado
  rechazado --> enviando: PUT corrige (revision+1)
  aceptado --> anulacion_en_proceso: RA / RC
  anulacion_en_proceso --> anulado
  aceptado --> [*]
  anulado --> [*]
```

`status` (estado interno del sistema) y `sunat_status` (réplica del estado de la API) son columnas separadas.

## 6. Frontend: estándar shadcn/ui

### 6.1 Inventario de componentes por módulo

| Componente shadcn/ui | Uso principal |
|---|---|
| Sidebar, Breadcrumb, DropdownMenu, Avatar, Separator, Sheet (móvil) | Layout, menú de usuario, selector de empresa y sucursal |
| Card | KPIs, tarjetas de configuración, resumen de caja |
| Chart | Dashboard y reportes |
| Table + patrón Data Table (TanStack) | Productos, clientes, ventas, comprobantes, kardex, movimientos, sucursales, series, usuarios, logs |
| Pagination | Pie de las Data Tables (paginación del servidor) |
| Input, Label, Textarea, Select, Checkbox, RadioGroup, Switch | Formularios |
| Field / Form | Estructura uniforme de campos (label, control, descripción, error) |
| Combobox (Popover + Command) | Cliente, producto, ubigeo, código SUNAT, unidad |
| Command | Buscador del POS y paleta de comandos global (Ctrl+K) |
| Calendar + Popover (Date Picker, Date Range Picker) | Filtros de fecha, vencimiento de cuotas |
| Dialog | Formularios cortos (alta rápida de cliente, cobro, crear series) |
| AlertDialog | Confirmaciones destructivas o fiscales (anular, regenerar credenciales, cambiar de régimen) |
| Sheet / Drawer | Edición lateral; Drawer para el carrito en móvil |
| Tabs | Configuración, detalle de comprobante, detalle de cliente |
| Badge | Estados (SUNAT, venta, caja, stock) |
| Tooltip | Ayuda contextual, íconos de acción |
| Alert | Errores persistentes (credenciales inválidas, SUNAT caída, empresa no lista) |
| Sonner | Notificaciones de éxito y error tras acciones |
| Skeleton | Carga de props diferidas |
| Progress | Subida de archivos, cupo del plan |
| Accordion, Collapsible | Detalle de diferencias de sincronización, filtros avanzados |
| ScrollArea | Carrito, listas largas |
| ToggleGroup | Selector de tipo de comprobante en el POS |

### 6.2 Sistema de diseño

| Token | Definición |
|---|---|
| Base | Tema `neutral` de shadcn, variables CSS en `app.css` (`--background`, `--foreground`, `--primary`, …) con modo claro y oscuro |
| Color primario | Un azul sobrio (p. ej. `oklch(0.45 0.12 255)`) solo para acciones primarias y estado activo de la navegación |
| Colores de estado | `success` (aceptado, pagado), `warning` (pendiente, por vencer), `destructive` (rechazado, anulado, diferencia de caja), `info` (enviado). Se añaden como variables y variantes de Badge, **sin** otros colores |
| Tipografía | `Inter` (o Geist del starter kit); escalas `text-sm` (tablas y formularios), `text-base` (contenido), `text-xl/2xl` (títulos de página); cifras con `tabular-nums` |
| Espaciado | Escala de Tailwind; páginas con `p-4 md:p-6`, `gap-4` entre bloques y `space-y-2` dentro de campos |
| Radios | `--radius: 0.5rem` (por defecto de shadcn) |
| Sombras | Solo `shadow-xs` en Cards y popovers; sin sombras decorativas |
| Bordes | `border` 1 px con el token `--border`; sin bordes dobles ni Cards anidadas |
| Botones | Variantes de shadcn únicamente: `default` (primaria, una por vista), `secondary`, `outline`, `ghost`, `destructive`, `link`; tamaños `sm`, `default`, `icon` |
| Formularios | Etiqueta arriba, ayuda debajo, error en `text-destructive` debajo del control; botón primario a la derecha del pie; estado `processing` de Inertia → botón deshabilitado + spinner |
| Carga | Skeleton para datos; spinner solo dentro de botones |
| Vacíos | `EmptyState` con ícono, texto y acción principal |
| Montos | Componente `<Money>`: `S/ 1,234.50` / `US$`, alineado a la derecha |
| Accesibilidad | Componentes Radix (foco, ARIA), contraste AA, atajos en el POS (F2 buscar, F9 cobrar, Esc cancelar), `aria-live` para el estado del comprobante |
| Responsive | Sidebar colapsable (offcanvas en móvil); las Data Tables ocultan columnas secundarias en `sm`; POS en dos columnas desde `lg` y con Drawer de carrito en móvil |

### 6.3 Reglas de implementación del frontend

- Los componentes de `components/ui` se agregan **solo** con `npx shadcn@latest add <componente>` y no se modifican, salvo los tokens. Las variantes nuevas se crean como envoltorios en `components/shared`.
- Formularios con `useForm` de Inertia (errores del Form Request, `processing`, `recentlySuccessful`); validación del cliente solo para la experiencia de uso (el carrito del POS).
- Tablas con paginación, orden y filtros **del lado del servidor** (query string → Controller → `paginate()`), con `preserveState` y `preserveScroll`.
- Props compartidas (`HandleInertiaRequests`): `auth.user` (id, nombre, email), `auth.permissions[]`, `company` (id, ruc, razón social, logo, `billing_ready`), `establishment`, `flash`. **Nunca** la integración ni los secretos.
- Props pesadas con `Inertia::defer()` y Skeleton.
