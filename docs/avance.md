# Avance de implementación

Plan completo en [analisis/12-plan-implementacion.md](analisis/12-plan-implementacion.md).

| Fase | Estado | Notas |
|---|---|---|
| 1 · Análisis y verificación de la API | 🟡 Análisis listo; **verificación en beta pendiente** | Faltan credenciales de una empresa beta y la documentación `documentacion/*.md` del proveedor para las pruebas P-RESP-1, P-IDEM-1, P-CORR-1, P-ERR-1, P-WH-1, P-PDF-1 y P-EMP-1 |
| 2 · Configuración del proyecto | ✅ Completa (13/11/2026) | Ver detalle abajo |
| 3 · Seguridad y usuarios | ✅ Completa (13/11/2026) | Ver detalle abajo |
| 4 · Configuración de empresa e integración API | 🟡 Núcleo completo (13/11/2026) | Funciona con el simulador; **falta validar contra la API real** (ver «Fase 4») |
| 5 · Clientes y productos | ✅ Completa (14/11/2026) | Consulta DNI/RUC y códigos SUNAT con el simulador; mismas reservas que la Fase 4 |
| 6 · Inventario | ✅ Completa (14/11/2026) | Sin revisión visual en navegador (ver «Fase 6») |
| 7 · Ventas y caja | ✅ Completa (14/11/2026) | Sin revisión visual en navegador; cotizaciones pendientes (ver «Fase 7») |
| Configurabilidad | ✅ (14/11/2026) | Preferencias por empresa desde un catálogo único (ver «Configurabilidad») |
| 8 · Facturación electrónica | ✅ Completa contra el simulador (15/11/2026) | 8a–8f: factura, boleta, NC, ND, bajas, resúmenes, correcciones, guías, verificación en SUNAT y webhook. **Falta validar contra la API real (Fase 1)** |
| 9 · Reportes y panel | ✅ Completa contra el simulador (15/11/2026) | 9a panel, 9b reportes locales, 9c reportes fiscales de la API y ZIP contable. **Falta ver la forma real de las respuestas (Fase 1)** |
| 10 · Pruebas integrales | 🟡 10a–10c completas (15/11/2026) | Seguridad, concurrencia en MySQL y recuperación. Falta medir la cobertura (sin xdebug ni pcov) y el E2E del POS en navegador |
| 11 · Optimización y despliegue | 🟡 Completa salvo la verificación final del p95 (15/11/2026) | Índices y consultas medidos con 100 000 ventas, cabeceras de seguridad, respaldos con restauración probada, monitoreo, rotación de APP_KEY y guía de despliegue (`docs/despliegue.md`) |

## Fase 2: qué quedó instalado

**Versiones reales** (difieren de algunas suposiciones de `06-arquitectura.md`):

| Pieza | Versión | Nota |
|---|---|---|
| Laravel | 13.42 | Starter kit oficial de React, rama `main` (el tag 1.0.1 de Packagist es antiguo: Laravel 12 + Ziggy) |
| PHP | 8.3.30 (Laragon) | — |
| Inertia | 3 (laravel y react) | — |
| React / TypeScript | 19.2 / 5.7 | Con React Compiler (babel) |
| Rutas tipadas | `laravel/wayfinder` | En lugar de Ziggy |
| Autenticación | Laravel Fortify (login, registro, verificación de email, 2FA y *passkeys*) | Del starter kit |
| Build / lint / formato | Vite+ (`vp`): `npm run dev`, `npm run build`, `npm run check`, `npm run types:check` | Reemplaza ESLint/Prettier del plan |
| Pruebas PHP | **PHPUnit 12** (no Pest) | Es lo que trae el starter kit; se mantiene |
| Análisis estático | Larastan (`vendor/bin/phpstan analyse`) y Pint | — |
| shadcn/ui | Estilo `new-york`, base `neutral` | 42 componentes en `resources/js/components/ui` |
| Tablas | `@tanstack/react-table` **8.21** | La v9 cambió la API; la guía *Data Table* de shadcn usa v8 |
| Permisos | `spatie/laravel-permission` 8.5 con **teams** (`team_foreign_key = company_id`) | Tablas migradas |
| Auditoría | `spatie/laravel-activitylog` 4.12 | Tablas migradas |
| Decimales | `brick/math` | — |
| Idioma | `laravel-lang/common` (dev) → `lang/es` | — |
| Pendientes de instalar cuando se usen | `openspout/openspout` (Excel) y `barryvdh/laravel-dompdf` (PDF de reportes) | Fase 9 |

**Configuración:** MySQL `db_sistema_ventas` (utf8mb4), `APP_TIMEZONE=America/Lima`, `APP_LOCALE=es`, `APP_FAKER_LOCALE=es_PE`, colas `database`, `APP_URL=http://curso-sistema-11-13-2016.test` (recargar Laragon para crear el host virtual).

**Base de frontend creada:**
- Tokens de diseño en `resources/css/app.css`: primario azul `oklch(0.45 0.12 255)`, colores de estado `success`, `warning` e `info` (claro y oscuro) y la utilidad `tabular-amount` para montos.
- `components/shared/`: `PageHeader`, `EmptyState`, `Money`, `StatusBadge` / `SunatStatusBadge`, `Can`.
- `components/tables/`: `DataTable` (paginación, orden y búsqueda del lado del servidor con la query string), `DataTablePagination`, `DataTableColumnHeader`.
- `hooks/use-can.ts` + prop compartida `auth.permissions` (vacía hasta la Fase 3).
- `lib/money.ts` (formato `es-PE`, solo para mostrar).
- `config/navigation.ts`: navegación agrupada por módulo, filtrada por permiso. Sidebar en español, sin los enlaces de ejemplo.
- Panel con `PageHeader` y `EmptyState`.

**Verificación:** `npm run check` ✅, `npm run types:check` ✅, `npm run build` ✅, Pint ✅, PHPStan ✅, PHPUnit 42/42 ✅. Además, `/login` responde 200 y `/dashboard` sin sesión redirige al login.

**Pendiente de la Fase 2 que pasó a la Fase 3:** traducir las pantallas del starter kit (✅ hecho en la Fase 3).

## Fase 3: qué quedó hecho

**Decisiones tomadas** (reversibles):
- **Registro público cerrado** salvo en la primera instalación (sin usuarios). Se abre con `ALLOW_PUBLIC_REGISTRATION=true` (`config/ventas.php`). El primer usuario crea su empresa (`/empresas/crear`) y queda como Administrador; el resto los crea un administrador.
- **Sin autoeliminación de cuenta:** se quitaron la ruta `DELETE settings/profile` y su UI. El acceso se gestiona por empresa (`company_user.is_active`).
- **Roles del sistema globales** (`company_id` null): Administrador, Supervisor, Vendedor y Cajero. Cada empresa puede crear roles propios. El Administrador pasa todos los `Gate` (`Gate::before`).

**Backend:**
- Tablas: `companies` (mínima: RUC, razón social, nombre comercial, estado), `company_user` (con `is_active`), `users.default_company_id` y `users.last_login_at`, `activity_log.company_id`.
- `App\Domain\Company`: modelo `Company`, `CompanyContext` (servicio *scoped*; fija el team de Spatie), `CompanyOnboarding`, `CreateCompanyAction`.
- `App\Domain\Security`: `PermissionCatalog` (40 permisos en 10 grupos), `SystemRole`, `CompanyRoles` y `CompanyRoleService`.
- `App\Domain\Users\Actions`: alta y edición de usuarios por empresa. Reglas: nadie se quita su propio acceso y siempre queda al menos un Administrador activo.
- Middleware `company` (`EnsureCompanyContext`): resuelve la empresa activa desde la sesión o la predeterminada y verifica el acceso. Sin empresa → alta (si está permitida) o `/empresas/sin-acceso`.
- `App\Http\Support\ListQuery`: búsqueda, orden con lista blanca y filas por página, para todas las Data Tables.
- Regla `App\Rules\Ruc` (dígito verificador módulo 11).
- Props compartidas con lista blanca: `auth.user` (sin campos sensibles), `auth.permissions`, `company` y `companies`.
- Auditoría: login (con empresa), empresa creada, usuarios y roles. Seeders: `PermissionSeeder` (idempotente) y `DemoSeeder`.

**Frontend:**
- Páginas: `company/onboarding`, `company/no-access`, `admin/users`, `admin/roles` y `admin/activity`.
- Componentes: selector de empresa en el sidebar, `UserFormDialog`, `RoleSheet` (matriz de permisos por módulo) y `visitList` para filtros de tablas.
- Todo el starter kit traducido al español (login, registro, recuperación de contraseña, 2FA, passkeys, perfil, seguridad y apariencia).

**Pruebas:** 79/79 (aislamiento entre empresas, onboarding, registro, usuarios, roles, props sin secretos, actividad de login y RUC). PHPStan nivel 7, Pint, lint, tipos y build en verde. Verificación manual en Chrome con el usuario demo: login, usuarios, edición, creación y eliminación de rol, y actividad.

**Datos demo** (`php artisan db:seed --class=DemoSeeder`, contraseña `password`): `admin@demo.test`, `supervisor@demo.test`, `vendedor@demo.test` y `cajero@demo.test`, en la empresa RUC 20131312955.

**Pendientes que pasan a la Fase 4:**
- Crear el trait `BelongsToCompany` (diseño en `analisis/05` §11) junto con el primer modelo por empresa (`establishments`). Se retiró de la Fase 3 porque ningún modelo lo usaba todavía y PHPStan lo marca como código sin uso.
- `establishment_user` (sucursales permitidas por usuario) se crea con `establishments`.
- Completar `companies` con dirección fiscal, ubigeo y logo.

**Nota de desarrollo:** en la página de login, Chrome puede abrir su selector nativo de llaves de acceso (passkeys) al escribir el correo. Se cierra con Esc.

## Fase 4: qué quedó hecho

**Estado:** el núcleo funciona de punta a punta **contra el simulador local**. Contra la API real solo están verificados el formato general de las respuestas y el error 401. La forma de los `datos` de cada endpoint es un **supuesto** (la colección no trae ejemplos de respuesta).

**Dónde están los supuestos (lo único que hay que ajustar con credenciales beta):**
- `app/Integrations/SunatApi/Mapping/ResponseMapper.php`: nombres de campos de `GET /empresa`, `/sucursales` y `/series`, deducidos de los cuerpos de solicitud de la colección (`razon_social`, `cod_local`, `tipo`…) y de las descripciones (`tasa_igv_vigente`).
- `ConfigurationApi::regenerateCredentials()`: supone que la respuesta trae `api_key` y `api_secret`.
- `ApiResponse::list()`: tolera listas planas o paginadas (`datos.data`).
- Pruebas: `tests/Support/FakesSunatApi.php` y `tests/Unit/ResponseMapperTest.php`.

**Backend:**
- Tablas: `company_settings`, `api_integrations` (key y secret cifrados), `establishments`, `establishment_user`, `document_series`, `certificates`, `api_sync_logs` + `api_sync_changes`, `api_connection_logs`, y campos fiscales en `companies`.
- Trait `BelongsToCompany` (scope global por empresa y asignación automática) aplicado a todos los modelos nuevos.
- `App\Integrations\SunatApi`: cliente HTTP con credenciales por empresa (se leen al usar, no al encolar), errores normalizados (401, 422, 5xx/timeout), logs sin cabeceras ni cuerpos, lista blanca de hosts (SSRF) y `ConfigurationApi` con las rutas de la colección (#3, #5, #7, #9, #13–#24, #45, #199).
- Simulador sin conexión (`SUNAT_API_SIMULATOR=true`, solo fuera de producción; credenciales `sim-key` / `sim-secret`).
- Servicios: `IntegrationCredentialService` (valida **antes** de guardar, rechaza credenciales de otro RUC, conserva el secret si se deja vacío, prueba de conexión en 3 niveles, regeneración con bloqueo), `ConfigurationSyncService` (diferencias → borrador → aplicar solo lo seleccionado; el correlativo nunca baja; asigna sucursal y series predeterminadas), `EstablishmentService` y `DocumentSeriesService` (escriben en la API y luego en MySQL), `CompanyProfileService` (datos y régimen vía `PUT /empresa`; certificado en streaming, sin guardarse) y `CompanyReadinessService` (checklist).
- Rutas `/configuracion/*` con `settings.view` para ver y permisos específicos para cada acción.

**Frontend:** Configuración con 7 pestañas: Resumen (checklist «lista para facturar»), Integración API (credenciales *write-only*, estado, prueba de conexión, regenerar con confirmación, historial), Empresa (datos fiscales y régimen tributario con aviso de impacto), Sucursales, Series (alta en lote con validación de prefijos), Certificado y Sincronización (diferencias campo a campo, sistema → API, con selección).

**Pruebas:** 107/107. Verificación en Chrome con el simulador: conexión, sincronización completa (empresa, 2 sucursales y 2 series), checklist en 4 de 5 y alta de series con error y con éxito.

**Pendiente de la Fase 4** (no bloquea la Fase 5):
1. **Verificar contra la API beta** y ajustar `ResponseMapper` (pruebas P-RESP-1 y P-EMP-1 de `analisis/11`).
2. Asistente de recuperación de credenciales (`/credenciales/recuperar`, #11–#12).
3. Subida de logo (`/empresa/logo`, #6).
4. Alta de empresa nueva en la API (`/registro`, #1), si se necesita.
5. Catálogo de ubigeo (`/catalogos/ubigeo/*`) para un selector; por ahora el ubigeo se escribe (6 dígitos).
6. Jobs programados: revalidación diaria de credenciales y detección diaria de diferencias.
7. Mostrar el plan y el uso (`/suscripcion/uso`).
8. Confirmación antes de eliminar una serie sin uso (hoy se elimina directamente desde el menú).
9. El receptor del webhook pasa a la Fase 8 (su payload no está documentado).

## Fase 5: qué quedó hecho

**Backend:**
- Tablas: `units` (catálogo 03 SUNAT, global, 26 unidades sembradas), `categories` (un nivel de subcategorías), `price_lists`, `products`, `product_barcodes`, `product_prices`, `product_images`, `customers`, `customer_addresses` y `customer_lookups`. Todas las de empresa usan `BelongsToCompany`; los maestros tienen eliminación lógica.
- Enums `IgvAffectation` (catálogo 07: 10, 17, 20, 30 y 40; las gratuitas se eligen por línea al vender) e `IdentityDocumentType` (catálogo 06), y regla `IdentityDocumentNumber` (DNI de 8 dígitos, RUC con dígito verificador, CE y pasaporte).
- Productos: código único por empresa (incluye eliminados), códigos de barras únicos por empresa (se liberan al eliminar), precios **con IGV** y 6 decimales, precio mínimo ≤ precio de venta, servicios sin stock, listas de precios, hasta 6 imágenes (disco `public`, carpeta por empresa) y código SUNAT de 8 dígitos.
- Clientes: un documento por empresa (si estaba eliminado, se restaura), el documento no se edita, varias direcciones con una fiscal y el cliente genérico «Clientes varios» (`0` / `99999999`, ejemplo #87), que se crea con cada empresa y no se puede eliminar.
- API: `LookupApi` con `GET /buscar-documento` (#32) y `GET /catalogos/producto-sunat` (#315), con caché de 1 día para el catálogo. La consulta **no guarda** al cliente: devuelve los datos para revisarlos y avisa si el RUC no está ACTIVO/HABIDO o si el cliente ya existe. Cada consulta queda registrada.
- ⚠️ La forma de las respuestas de esas dos rutas también es un **supuesto** (`ResponseMapper::person()` y `::sunatProducts()`).
- El simulador responde las dos rutas: RUC 20131312955, 20100070970 y 20601234567 (este último con estado de baja); un DNI que termina en 0 da «no encontrado».

**Frontend:** Productos (Data Table con imagen, filtros por categoría y estado, búsqueda por código, nombre o código de barras), formulario de producto (datos, precios con valor sin IGV calculado con la tasa **de la empresa**, precios por lista, datos tributarios con buscador de código SUNAT, códigos de barras, imágenes), Categorías, Listas de precios, Clientes (Data Table con filtro por tipo de documento) y formulario de cliente (consulta DNI/RUC con revisión y avisos, direcciones y condiciones comerciales). Menú: grupos «Catálogo» y «Clientes».

**Pruebas:** 128/128 (unicidades, validación de documentos, restauración, aislamiento entre empresas, permisos, imágenes con `Storage::fake`, consulta con `Http::fake`). Prueba de humo HTTP con el usuario demo: las 10 páginas responden con su componente y la consulta de RUC y el buscador SUNAT funcionan con el simulador.

⚠️ **No hubo revisión visual en el navegador** en esta fase (la extensión de Chrome no estaba disponible). Tipos, lint y build están en verde, pero los errores de ejecución en el navegador no se pudieron descartar.

**Datos demo:** `php artisan db:seed --class=DemoSeeder` carga 4 productos (laptop, mouse, bolsa con ICBPER y un servicio), la lista «Mayorista» y 2 clientes.

**Pendiente (no bloquea la Fase 6):**
- Stock inicial y stock mínimo por almacén → Fase 6.
- Página de detalle del cliente con historial de compras y saldo → Fase 7.
- Selector de ubigeo (hoy se escriben los 6 dígitos).
- Importación masiva de productos (CSV).
- Precios por cantidad (tramos) en las listas de precios.
- Unidades de medida propias de la empresa (hoy solo las del catálogo SUNAT sembrado).

## Fase 6: qué quedó hecho

**Backend:**
- Tablas: `warehouses` (por sucursal, uno predeterminado), `product_stocks` (stock, mínimo y costo promedio por almacén), `stock_movements` (kardex), `inventory_adjustments` + ítems y `stock_transfers` + ítems.
- `InventoryService::move()` es el **único punto que modifica stock**:
  - bloquea la fila con `SELECT … FOR UPDATE`;
  - procesa las líneas ordenadas por producto (evita deadlocks);
  - calcula el **costo promedio ponderado** en las entradas; las salidas salen al costo promedio;
  - bloquea el stock negativo salvo que la empresa lo permita (`company_settings.allow_negative_stock`);
  - todo o nada: si una línea falla, no se aplica ninguna;
  - cálculo con `brick/math`, nunca con `float`.

  Las ventas de la Fase 7 usarán este mismo método (los tipos `venta` y `devolucion_venta` ya existen).
- Kardex **inmutable**: el modelo lanza una excepción ante cualquier intento de modificar o borrar un movimiento; los errores se corrigen con otro movimiento.
- Ajustes: entrada (motivos: inventario inicial, compra, producción…), salida (merma, daño, vencimiento, consumo interno…) y conteo físico, que solo registra la diferencia con el stock del sistema. Flujo borrador → aprobado o anulado. Con permiso `inventory.approve` se puede «registrar y aplicar» en un paso; sin él, queda en borrador.
- Transferencias: borrador → enviada (sale del origen al costo promedio) → recibida (entra al destino con el mismo costo). Si se anula una enviada, el stock vuelve al origen.
- Almacén predeterminado automático al crear o sincronizar una sucursal. No se elimina un almacén predeterminado ni uno con stock.
- No se elimina un producto con stock ni se le quita el control de stock si tiene existencias. Una sucursal con movimientos no se elimina: se desactiva.
- Buscador JSON de productos (`/catalogo/productos/buscar`): código, nombre o código de barras exacto, con el stock del almacén elegido. Lo reutilizará el POS.

**Frontend:** Stock (valorizado, filtros por almacén y categoría, «solo bajo mínimo», edición del stock mínimo), Kardex (producto, almacén y fechas; saldo y costo promedio por movimiento), Ajustes (listado, alta con buscador y lector de código de barras, detalle con aprobar o anular), Transferencias (listado, alta, detalle con enviar, recibir o anular) y Almacenes. Menú: grupo «Inventario».

**Pruebas:** 143/143. Incluyen el costo promedio (10×5 + 30×7 → 6.5), stock negativo, rollback de un movimiento con varias líneas, kardex inmutable, invariante kardex = stock, conteo por diferencia, permisos de aprobación, transferencias con costo y anulación, reglas de almacenes y aislamiento entre empresas. Prueba de humo HTTP de las 9 páginas y del buscador.

⚠️ **Sin revisión visual en el navegador** (la extensión de Chrome sigue sin estar disponible).

⚠️ **Concurrencia:** el bloqueo `FOR UPDATE` funciona en MySQL, pero las pruebas corren en SQLite en memoria, que no lo prueba. La prueba de concurrencia real (dos ventas simultáneas del último ítem) queda para la Fase 10 contra MySQL.

**Datos demo:** `DemoSeeder` crea los almacenes y un inventario inicial aprobado (12 laptops, 40 mouses y 500 bolsas).

**Pendiente:**
- Alertas de stock mínimo (notificación y widget) → Fase 9 (dashboard). Hoy se ven en Stock con el filtro «solo bajo mínimo».
- Guía de remisión para transferencias entre establecimientos (motivo 04) → Fase 8.
- Sucursales permitidas por usuario (`establishment_user`) → en la Fase 7 se aplica en caja y POS; falta asignarlas desde la pantalla de usuarios.
- Exportar el kardex a Excel o PDF → Fase 9.

## Fase 7: qué quedó hecho

**Backend:**
- Tablas: `payment_methods`, `cash_registers`, `cash_sessions`, `cash_movements` (inmutable), `cash_counts`, `sales`, `sale_items` (copia de los datos del producto), `sale_installments`, `payments`; `company_settings.icbper_amount` (S/ 0.50 por defecto).
- **`SaleCalculator`** (puro, `brick/math`): valor unitario, base, IGV, ICBPER, IVAP al 4 %, op. gravadas/exoneradas/inafectas/exportación, descuento por línea y descuento global prorrateado (el residuo va a la última línea). Pruebas doradas con los ejemplos de la carpeta «04. Facturas» de la colección. Espejo exacto en TypeScript (`resources/js/lib/sale-calculator.ts`, enteros BigInt), comprobado contra los mismos casos.
- **`ConfirmSaleAction`**: una sola transacción (venta, ítems, cuotas, pagos, movimientos de caja y salida de stock vía `InventoryService::move()`). El backend recalcula todo. Reglas:
  - la factura exige un cliente con RUC; el Nuevo RUS no emite facturas;
  - una boleta desde `boleta_identification_threshold` exige un cliente identificado;
  - cambiar el precio o vender por debajo del precio mínimo exige `sales.discount.override`;
  - al contado, los pagos deben sumar el total; solo el efectivo da vuelto; la transferencia exige referencia;
  - al crédito: cliente identificado, cuotas con fechas futuras y crecientes que sumen el saldo, y control de la línea de crédito;
  - cobrar (contado o pago inicial) exige un turno de caja abierto; una venta 100 % al crédito no lo necesita;
  - `idempotency_key` UNIQUE: el doble clic devuelve la misma venta (verificado por HTTP contra MySQL).
- `VoidSaleAction`: anula ventas cuyo comprobante aún no se emitió. Reingresa el stock **al costo con que salió**, anula los pagos y registra la devolución en el turno original (si sigue abierto) o en el turno de quien anula.
- `CollectPaymentAction`: cuentas por cobrar. El cobro entra a la caja del cobrador y se aplica a las cuotas por orden de vencimiento.
- Caja (`CashSessionService`):
  - un solo turno abierto por caja y por usuario: bloqueo de la caja más índices únicos sobre columnas generadas (también en MySQL);
  - apertura con monto o arqueo por denominación;
  - ingresos, egresos y retiros manuales (no se retira más efectivo del disponible);
  - efectivo esperado = inicial + movimientos de medios que afectan caja;
  - cierre con arqueo; si hay diferencia, el motivo es obligatorio;
  - resumen por medio de pago y por tipo de movimiento.
- Una caja por sucursal, creada junto con su almacén predeterminado (alta, sincronización y datos demo). No se elimina una sucursal con ventas o turnos.
- Medios de pago predeterminados por empresa (efectivo, tarjetas, Yape, Plin, transferencia), creados la primera vez que se usan.
- `EstablishmentAccess`: aplica `establishment_user` (sin filas = todas las sucursales) al abrir caja y a la sucursal del POS.
- El rol del sistema **Vendedor** ahora tiene `cash.open`: sin caja no podría vender al contado.
- Kardex: el origen de los movimientos de venta muestra el código de la venta.

**Decisión de cálculo (a confirmar en la Fase 1):** el IGV por línea se obtiene por diferencia: importe = round(precio × cantidad − descuento, 2), base = round(importe / (1 + t), 2), IGV = importe − base. Con IGV = round(base × t, 2), como estaba en `04 §5.4`, un producto de S/ 10 se cobraría S/ 9.99 y 10 unidades S/ 100.01. La diferencia frente a round(base × t) es como mucho 0.01 por línea, dentro de la tolerancia de SUNAT. Si la API calcula distinto, la Fase 8 lo detectará con `totals_mismatch`.

**Descuentos:** se expresan con IGV y se guardan por línea (`discount_amount` incluye la parte prorrateada del descuento global). La colección no aclara si el `monto` de `descuentos`/`descuentos_globales` lleva IGV (#55, #56). En la Fase 8 se decidirá entre enviarlos como descuento o como precio unitario efectivo, después de verificarlo en beta.

**Frontend:**
- **POS** (pantalla 6):
  - búsqueda con lector de código de barras y flechas;
  - cliente con búsqueda y alta rápida con consulta DNI/RUC;
  - tipo de comprobante, lista de precios, cantidades, descuento por línea y global;
  - totales en vivo y avisos de las reglas;
  - diálogo de cobro con pagos mixtos, vuelto, botones de monto rápido y crédito con generador de cuotas;
  - atajos F2 (buscar) y F9 (cobrar); resultado con el vuelto.
- Ventas: historial con filtros (tipo, cobro, estado, fechas) y detalle con anular y registrar cobro.
- Cuentas por cobrar: el mismo historial filtrado (`?payment=por_cobrar`).
- Caja: turnos, apertura, detalle del turno (movimientos, resumen, arqueos, ingreso o egreso, cierre con diferencia en vivo) y administración de cajas.
- Menú: grupo «Ventas».

**Pruebas:** 195/195. Incluyen:
- calculador: 10 casos dorados, total exacto al precio mostrado, prorrateo, IVAP y validaciones;
- venta: confirmación completa, idempotencia, sin caja, pagos insuficientes, referencia obligatoria, rollback por stock, servicios sin stock, factura/RUC, umbral de boleta, nota de venta, permisos de precio, lista de precios, reglas del crédito;
- caja: un turno por caja y usuario, arqueo, esperado y cierre con motivo, retiros, inmutabilidad;
- anulación (costo original y devolución de caja) y cobros por cuota;
- HTTP: páginas, permisos del Vendedor y del Cajero, aislamiento entre empresas, JSON del POS.

También se ejecutó por HTTP contra MySQL (servidor local, cajero demo) un flujo completo: venta con doble envío (una sola venta), esperado 399.00 y cierre sin diferencia, kardex con el origen «V-000004».

⚠️ **Sin revisión visual en el navegador:** la extensión de Chrome no estaba conectada. Las páginas cargan (prueba de humo) y pasan tipos y lint, pero la maquetación del POS no se ha visto.

**Datos demo:** `DemoSalesSeeder` abre un turno del cajero (S/ 200) y registra una boleta con ICBPER, una factura con pago mixto (efectivo + Yape) y una factura al crédito en dos cuotas.

**Pendiente:**
- `electronic_documents` (`por_emitir`) y su emisión → Fase 8. Hoy la venta guarda `document_status = por_emitir` (o `no_aplica` en la nota de venta).
- Anulación de ventas con comprobante emitido (RA/RC/NC) y devoluciones parciales → Fase 8.
- Cotizaciones locales convertibles en venta → pendiente (no se implementó en esta fase).
- Impresión del ticket 80/58 mm y A4 → Fase 8 (PDF de la API).
- PDF del cierre de caja → Fase 9.
- Administración de medios de pago desde la interfaz (hoy: predeterminados).
- Asignación de sucursales por usuario desde la pantalla de usuarios.
- Operaciones gratuitas (afectaciones 11–16, 21, 31–37) y venta en dólares → Fase 8, con los payload builders.

## Configurabilidad (pedido del usuario: «todo debe ser configurable o dinámico»)

- **Catálogo único de preferencias** (`app/Domain/Company/Settings/PreferenceCatalog.php`): cada preferencia declara grupo, tipo (boolean, integer, decimal, string, select, multiselect, decimal_list), valor por defecto, límites, ayuda y si vive en una columna propia de `company_settings` o en el JSON `preferences`. `Preferences` valida con esas reglas, guarda solo lo que difiere del valor por defecto, registra el cambio en la actividad y se cachea por empresa durante la petición.
- **Configuración › Preferencias** se dibuja sola desde el catálogo: agregar una preferencia nueva no requiere tocar la interfaz. Permiso nuevo `settings.preferences`.
- Ahora configurable (antes fijo en el código): comprobantes habilitados y predeterminado del POS, umbral de boleta, exigir turno de caja para cobrar, permitir crédito, máximo de cuotas y días entre cuotas, montos rápidos de efectivo, largo mínimo del motivo de anulación, ICBPER, tasa del IVAP, denominaciones del arqueo, tolerancia de diferencia en el cierre, permitir egresos sobre el efectivo, stock negativo, prefijos y dígitos de la numeración interna (V-, AJ-, TR-, CJ-) y todos los ajustes de facturación (ver Fase 8).
- **Configuración › Medios de pago**: alta, edición, orden, activación y eliminación (solo si no tienen pagos). Siempre queda al menos un medio de tipo efectivo activo.
- **Administración › Usuarios**: sucursales permitidas por usuario (sin marcar = todas). Se aplican al abrir caja y en el POS.
- Quedan fijas solo las reglas legales de SUNAT (p. ej. el Nuevo RUS no emite facturas, el consumidor final `0 / 99999999`) y los límites técnicos de validación (largo de los textos).

## Fase 8a: emisión de factura y boleta

**Qué hace:**
- Tablas `electronic_documents` (cliente, ítems y totales congelados; `status` interno + `sunat_status`), `electronic_document_items`, `electronic_document_installments`, `document_logs` (bitácora inmutable) y `document_files`.
- La venta con factura o boleta crea el comprobante «por emitir» **en la misma transacción**. La serie es la predeterminada activa de la sucursal (Configuración › Series); sin serie, la venta no se registra. La nota de venta no genera comprobante.
- `IssueElectronicDocumentJob` (después del commit, único por documento, sin reintentos automáticos) llama a `POST /facturas` o `POST /boletas` con los nombres de campo de la colección: `serie`, `fecha_emision`, `tipo_operacion` (0101, o 0200 si todo es exportación), `tipo_moneda`, `forma_pago`, `cliente`, `items`, `cuotas` y `fecha_vencimiento` en crédito, `enviar_automatico:false` en envío manual y `solo_registro:true` en boletas por resumen. No envía `correlativo`: lo asigna la API.
- Máquina de estados: `por_emitir → enviando → registrado → aceptado | rechazado`. Un 422 pasa a `error_validacion` (se reintenta desde la pantalla). Un timeout o 5xx pasa a `incierto` y **no se reintenta a ciegas**: una persona confirma que la API no lo registró (permiso `billing.retry`) o, si la empresa configura una cabecera de idempotencia confirmada por el proveedor, el seguimiento lo reintenta solo.
- `billing:track` (programado cada minuto) consulta `GET /{tipo}/{id}` con backoff configurable. Al agotar los intentos pasa a «requiere revisión».
- Al aceptarse descarga XML, CDR y PDF (según preferencia) al disco privado `companies/{uuid}/cpe/{tipo}/…` con sha256. Otros formatos de PDF se descargan bajo demanda.
- Se compara el total de la API con el local (`totals_mismatch`, alerta en la pantalla).
- La venta refleja el estado (`por_emitir`, `en_proceso`, `emitido`, `con_error`). La anulación local solo se permite si el comprobante no existe para SUNAT (por emitir, con error o rechazado); en ese caso se marca «anulado».
- Pantalla **Comprobantes** (`billing.view`): listado con filtros (tipo, estado, «con problemas», fechas) y detalle con estado, alertas, ítems, totales, cuotas, observaciones de SUNAT, archivos y bitácora. Acciones: emitir o reintentar, consultar estado, enviar a SUNAT (modo manual), «no se registró: reintentar».
- El simulador local implementa `POST /facturas|boletas`, `GET /{tipo}/{id}`, `/enviar` y `/xml|cdr|pdf`.

**Configurable (Preferencias › Facturación electrónica):** emitir al confirmar la venta, envío automático, boletas individuales o por resumen, formato de PDF predeterminado, archivos que se guardan, forma de enviar descuentos (precio efectivo o `descuentos` por ítem), primera consulta y máximo de consultas, nombre del parámetro del formato de PDF (`format` o `formato`; la colección usa ambos) y cabecera de idempotencia (vacía por defecto: la colección no documenta ninguna).

**Supuestos a verificar en beta (Fase 1):** la forma de la respuesta de la API está aislada en `ResponseMapper::document()`. La colección solo confirma `sunat_status` (con `pendiente` y `rechazado`), `serie` y `correlativo`; los nombres del código y el mensaje de SUNAT, del total y de las notas se dedujeron con alternativas.

**Verificación:** 217/217 pruebas. Además, flujo de punta a punta contra MySQL y el simulador: una boleta y una factura desde el POS, la cola procesó los jobs (B001-871 y F001-126 registrados), `billing:track` las dejó aceptadas, se guardaron XML, CDR y PDF y las ventas quedaron «emitido». Prueba de humo de todas las páginas nuevas.

⚠️ **Revisión visual pendiente:** la extensión de Chrome se conectó, pero la pestaña se congeló en el inicio de sesión (probablemente por el selector nativo de llaves de acceso). Las pantallas cargan y pasan tipos y lint, pero nadie las ha visto todavía.

**Pendiente de la Fase 8:**
- ~~8b: notas de crédito y de débito~~ → hecha (ver «Fase 8b»).
- ~~8c: anulación y resumen diario~~ → hecha (ver «Fase 8c»).
- ~~8d: corrección de rechazados y eliminación de boletas~~ → hecha (ver «Fase 8d»).
- 8e: guías de remisión; `consultar-cpe` y `consultar-cdr`; webhook.
- Impresión del ticket desde el POS (hoy se descarga el PDF desde Comprobantes).
- Operaciones gratuitas y venta en dólares.

## Fase 8b: notas de crédito y débito

**Qué hace:**
- Las notas son comprobantes 07 y 08 en `electronic_documents`, con `related_document_id`, motivo (`reason_code` / `reason_description`), devolución (`refund_mode`, `refund_status`, `refund_amount`) y `effects_applied_at`. Sus ítems guardan `product_id` y `source_item_id` (el ítem del documento afectado).
- Solo sobre facturas o boletas **aceptadas**. La serie de la nota se elige por la letra del documento afectado: FC/BC para crédito, FD/BD para débito (la predeterminada activa de la sucursal).
- Motivos: catálogo 09 SUNAT para crédito (01–12; el 13 no se ofrece porque la colección no trae ejemplo) y catálogo 10 para débito (01, 02, 03, 11, 12). Cada motivo define el modo del asistente:
  - **total** (01, 02, 06): copia íntegra del documento, con sus importes exactos;
  - **por ítem** (03, 05, 07, 08, 09): cantidad y precio editables, nunca por encima de lo original; en el 03 también se corrige la descripción;
  - **monto libre** (04, 10, 11, 12 y todas las de débito): descripción, cantidad, importe con IGV y afectación.
- Topes: la suma de las NC no supera el total del documento; una devolución por ítem no supera lo vendido menos lo ya devuelto; con NC previas ya no se admite una anulación o devolución total. Las notas rechazadas o anuladas no cuentan; las que tienen error de validación sí (se pueden reintentar).
- Payload según la colección (#107–#112, #122–#126): `serie`, `fecha_emision`, `tipo_moneda`, `doc_afectado_tipo`, `doc_afectado_serie`, `doc_afectado_correlativo` (como texto), `cod_motivo`, `des_motivo`, `cliente`, `items` y `enviar_automatico:false` en modo manual. Se emite con el mismo job, seguimiento y descargas que la 8a.
- **Efectos, solo cuando SUNAT acepta y una sola vez:**
  - crédito: reingreso de stock al costo con que salió (motivos configurables); estado de la venta (01/02 → anulada, 06 → devuelta, 07 → devuelta parcial o total); dinero según el modo elegido: *automático* (primero reduce la deuda y sus cuotas, el resto queda como devolución pendiente), *efectivo*, *saldo* o *ninguno*;
  - débito: agrega una cuota por cobrar a la venta (días de plazo configurables) y sube el saldo.
- La devolución pendiente la paga el cajero desde el detalle de la nota (`sales.collect`), con su turno abierto. Queda como egreso en la caja y no se paga dos veces.
- Pantallas: botones «Nota de crédito» y «Nota de débito» en el detalle de un comprobante aceptado; asistente con total en vivo y tope disponible; el detalle de la nota muestra el documento afectado, el motivo y la devolución; el documento afectado lista sus notas. Filtros nuevos en Comprobantes: notas de crédito o débito y «devoluciones pendientes». El kardex muestra la nota como origen del reingreso.
- Simulador: `/notas-credito` y `/notas-debito` con validación de los campos del documento afectado.

**Configurable (Preferencias › Notas de crédito y débito):** motivos disponibles de cada tipo, motivos que reingresan stock, efecto en dinero sugerido y días para pagar una nota de débito.

**Verificación:** 224/224 pruebas. Prueba de punta a punta contra MySQL y el simulador: series FC01, BC01, FD01 y BD01 creadas con el servicio real, NC 07 y ND 01 emitidas por HTTP sobre una factura aceptada, procesadas por la cola y `billing:track`. Resultado: venta «devuelta», reingreso de 1 unidad al costo 35.00, devolución de S/ 59.00 pendiente y deuda de S/ 5.90 por la ND.

**Supuestos a verificar en beta:** si las NC sobre boletas con envío por resumen deben ir con `solo_registro` (la colección no lo muestra); el motivo 13 de NC (cuotas).

## Fase 8c: anulación de comprobantes y resumen diario de boletas

**Qué hace:**
- Tablas `sunat_batches` (tipo `baja`, `resumen_anulacion` o `resumen`; ticket, estado, reintentos, efectos aplicados) y `sunat_batch_items` (comprobante, motivo y resultado por ítem).
- **Plan de anulación** (`VoidingService::plan`, F23):
  - factura, NC o ND aceptada dentro del plazo → comunicación de baja (`POST /anulaciones`);
  - boleta o sus notas (serie B) dentro del plazo → resumen de anulación (`POST /resumenes` con `anular[{id, motivo}]`);
  - factura o boleta fuera de plazo → nota de crédito con motivo 01 (el asistente se abre con el motivo ya elegido);
  - no aceptado → anulación local, como antes.

  No se admite una segunda anulación mientras haya una en curso; si SUNAT la rechaza, se puede volver a pedir.
- Payloads según la colección: RA con `fecha_generacion` (fecha de emisión), `fecha_comunicacion` (hoy) y `detalles[{tipo_documento, serie, correlativo, motivo}]` (#145); RC de anulación (#136); RC de envío `{fecha_resumen}` (#135); `enviar_automatico:false` en modo manual.
- Los lotes usan las mismas reglas que los comprobantes: reserva compare-and-set, sin reintentos a ciegas, seguimiento por ticket con `GET /{recurso}/{id}/estado` (en `billing:track`) y efectos una sola vez al aceptarse.
- **Efectos al aceptarse la anulación:** comprobante «anulado»; la venta queda anulada, el stock vuelve al costo original, los pagos y cuotas se anulan y lo cobrado queda como **devolución pendiente** en el comprobante, que paga la caja (mismo botón que las NC). Si se anula una nota que ya aplicó efectos, queda una advertencia en su bitácora para revisarlos.
- **Resumen diario:** las boletas «solo registro» ya no se consultan una por una (esperan el resumen); `billing:daily-summary` (cada 15 minutos) crea el resumen de cada fecha pendiente a partir de la hora configurada y recupera días anteriores. Al aceptarse, cada boleta pasa a aceptada (o queda con el error si SUNAT la rechaza dentro del RC), se reflejan las ventas y se descargan sus archivos. Botón manual «Enviar resumen» por fecha.
- Corrección de paso: las boletas en envío manual o por resumen ya no agotan las consultas automáticas mientras esperan.
- Pantallas: botón «Anular» en el detalle del comprobante (permiso `billing.void`) con la vía, el plazo y el aviso de vencimiento; nueva página **Bajas y resúmenes** (listado, boletas pendientes de resumen por fecha y detalle con ítems, resultado por comprobante y el JSON enviado).
- Simulador: `/anulaciones` y `/resumenes` (crear, `/estado`, `/enviar`, `/xml`, `/cdr`).

**Configurable (Preferencias › Anulaciones y resúmenes diarios):** plazo para anular por baja o resumen (7 días), día desde el que se avisa el vencimiento (5), resumen automático sí o no y su hora (23:00).

**Verificación:** 230/230 pruebas. Punta a punta contra MySQL y el simulador: anulación por RA de una factura aceptada (ticket → aceptado → factura y venta anuladas, devolución de S/ 59.00 pendiente) y resumen diario de una boleta «solo registro» (RC aceptado, boleta aceptada y 3 archivos guardados).

**Supuestos a verificar en beta:** la forma de la respuesta de `/estado` con el resultado por boleta (aislada en `ResponseMapper::batch()`); si `fecha_generacion` de la RA debe ser la fecha de emisión del comprobante (así lo indica SUNAT; en la colección coincide con `fecha_comunicacion`).

## Fase 8d: corrección de rechazados y eliminación de boletas no aceptadas

**Qué hace:**
- **Corregir** (permiso `billing.correct`), desde el botón «Corregir» del comprobante:
  - *Rechazado por SUNAT* (ya existe en la API): se envía `PUT /{recurso}/{id}` solo con las secciones que cambiaron, como en la colección: `cliente` e `items` en la factura (#75), `cliente` en la boleta (#96) y `des_motivo` en las notas (#118, #131). La API lo reenvía a SUNAT; el comprobante vuelve a «registrado», `revision` + 1 y se reinicia el seguimiento. Si la API rechaza la corrección, sigue «rechazado» con el mensaje.
  - *Error de validación* (nunca llegó a la API): se corrige en local y se emite de nuevo con `POST`.
  - Se corrigen los datos del cliente (validando el número y la regla factura = RUC y la de identificación de boletas), la descripción, unidad y códigos de los ítems y el sustento de las notas. **Los importes no se corrigen**: cambiarían la venta, el stock y la caja (para eso están las notas).
  - Cada corrección queda en la bitácora con el antes y el después.
- **Protección nueva:** `issue()` nunca hace un segundo `POST` de un comprobante que ya tiene `api_id` (evita duplicados aunque alguien cambie el estado).
- **Eliminar boleta no aceptada** (`DELETE /boletas/{id}`, #97, permiso `billing.void`): solo rechazadas o pendientes que no estén dentro de un resumen en curso. Queda anulada en el sistema (la venta muestra «Comprobante anulado») y la venta se puede anular en local (stock y caja).
- Simulador: `PUT` (reenvía) y `DELETE` (solo no aceptadas).

**Configurable (Preferencias › Facturación electrónica):** «Al corregir el cliente de un comprobante, actualizar también el maestro y la venta» (activado por defecto).

**Verificación:** 238/238 pruebas. Punta a punta con MySQL y el simulador: dos boletas a un cliente que el simulador rechaza; una se corrigió por HTTP (`PUT`, revisión 1 → aceptada, venta «emitido») y la otra se eliminó (`DELETE` → anulada, venta lista para anular).

## Fase 8e: guías de remisión remitente (tipo 09)

**Qué hace:**
- La guía es un comprobante 09 en `electronic_documents` (misma emisión, seguimiento, bitácora y descargas) con sus datos de traslado en `dispatch_guides`: motivo (catálogo 20), modalidad, fechas, peso y bultos, partida y llegada (con RUC y código de local), transportista, vehículo, conductores, indicadores y origen (venta o transferencia).
- Tres orígenes, desde el botón «Guía de remisión»:
  - **venta** (motivo 01): destinatario, partida (sucursal de la venta), llegada (dirección fiscal del cliente) e ítems precargados; los servicios se excluyen;
  - **transferencia** entre almacenes de distintas sucursales (motivo 04): destinatario = la propia empresa, RUC y código de local de partida y llegada;
  - **en blanco**, desde Comprobantes › «Nueva guía de remisión».
- Validaciones: ubigeos de 6 dígitos, fechas (traslado ≥ emisión), peso > 0, documento del destinatario, transporte público (01) con RUC válido del transportista, MTC y fecha de entrega, transporte privado (02) con placa y al menos un conductor (con licencia), salvo vehículo menor M1/L (indicador `SUNAT_Envio_IndicadorTrasladoVehiculoM1L`), y para el motivo 04 el mismo RUC de la empresa y locales distintos.
- Payload con los nombres de la colección (#156–#161): `destinatario`, `cod_traslado`, `mod_traslado`, `fecha_traslado`, `fecha_de_entrega_al_transportista`, `peso_total`, `und_peso_total`, `num_bultos`, `indicadores`, `partida_*`, `llegada_*`, `transportista`, `vehiculo` (`secundarios[{placa}]`), `conductor` o `conductores` (#160) e `items[{codigo, descripcion, cantidad, unidad}]`. La serie es la predeterminada activa de tipo guía (T…) de la sucursal.
- El estado se consulta por ticket con `GET /guias-remision/{id}/estado` (#169).
- El detalle del comprobante muestra el traslado (motivo, modalidad, partida, llegada, transportista, vehículo, conductores y origen). Filtro «Guías de remisión» en Comprobantes.
- Las guías no se corrigen por `PUT` (se emite una nueva) y no tienen vía de anulación en la colección: el plan de anulación lo indica.
- **Robustez nueva:** si la API devolviera un número o id ya usado por otro comprobante, el documento queda «requiere revisión» con el motivo, en lugar de atascarse en «enviando».
- Simulador: `/guias-remision`, `/estado` y descargas.

**Configurable (Preferencias › Guías de remisión):** motivos de traslado disponibles, modalidad de transporte predeterminada y unidad de peso predeterminada.

**Verificación:** 244/244 pruebas. Punta a punta con MySQL y el simulador: serie T001 creada con el servicio real, guía emitida por HTTP desde una venta (transporte privado) → registrada → aceptada por ticket con XML, CDR y PDF guardados.

**Pendiente:** guía de remisión transportista (GRT, tipo 31, #170–#174), corrección de guías rechazadas con `PUT` (#165) y vínculo de la guía en la factura (`guias[]`, #61).

## Fase 8f: verificación en SUNAT y webhook

**Qué hace:**
- **Verificar en SUNAT** (`GET /consultar-cpe`, #200–#203) desde el detalle de un comprobante con número: envía `ruc_emisor`, `tipo_doc`, `serie`, `correlativo`, `fecha_emision` y `monto_total`, guarda el resultado (`cpe_verifications`) y lo registra en la bitácora. Si SUNAT confirma «aceptado» o «anulado» y el estado local es otro (por ejemplo «requiere revisión»), lo aplica por el mismo camino que una respuesta de la API (efectos de notas, archivos y venta). Configurable.
- **Verificar comprobantes de terceros** (página «Verificar comprobantes»): RUC del emisor, tipo, serie, número, fecha e importe, con validación del RUC; historial de las últimas consultas (propias y de terceros). Caso típico: la factura de un proveedor antes de pagarla.
- **Recuperar CDR** (`POST /consultar-cdr`, #204, permiso `billing.retry`): descarga el ZIP archivado en SUNAT y reemplaza el CDR guardado (con sha256).
- **Webhook de la API:** la colección no documenta eventos, payload ni firma, así que se implementó como **aviso**:
  - URL por empresa `POST /webhooks/sunat-api/{uuid}/{token}`, activada desde Configuración › Integración (permiso `settings.integration.manage`). Del token solo se guarda el hash; la URL completa se muestra una vez. Se puede regenerar o desactivar.
  - Sin sesión ni CSRF (excluido), con límite de 120 por minuto; token incorrecto → 401.
  - Cada aviso se guarda (`webhook_events`, payload acotado) y un job vuelve a consultar con GET lo que menciona (`comprobante_id`, `id`, `serie`+`correlativo` o `ticket` de un lote); si no reconoce nada, consulta los comprobantes y lotes pendientes de la empresa (máximo 50). Nunca confía en el contenido del aviso.
- Simulador: `consultar-cpe` (códigos 0/1/2) y `consultar-cdr`.
- La forma de la respuesta de `consultar-cpe` está aislada en `ResponseMapper::cpe()` (SUPUESTO: códigos `estadoCp` de SUNAT 0–4 o su texto).

**Configurable:** «Si la verificación en SUNAT confirma otro estado, actualizar el comprobante» (Preferencias › Facturación electrónica).

**Verificación:** 250/250 pruebas. Punta a punta contra el servidor local: verificación de una boleta aceptada (resultado «Aceptado»), recuperación del CDR, verificación de un comprobante de tercero («No existe en SUNAT») y un aviso real por HTTP a la URL del webhook (token malo → 401; aviso válido → 202, la cola consultó la factura y quedó aceptada). Al terminar se desactivó el webhook de la demo.

**Pendiente para validar con el proveedor:** formato real del webhook (eventos, payload y firma) y respuesta de `consultar-cpe`; exportación ZIP contable (#205) → Fase 9.

## Fase 9a: panel

**Qué hace** (`DashboardController` + `Domain/Reports/Services/DashboardQueryService`):
- **Filtros en una fila:** sucursal y rango de fechas (por defecto, el mes en curso). Con `reports.view.all_branches` se puede ver «Todas» o cualquier sucursal; sin ese permiso, solo las asignadas (si pide otra, se usa la suya). Sin `dashboard.view`, el panel muestra solo una bienvenida.
- **Indicadores:** ventas de hoy, de la semana, del mes y del rango (sin las anuladas), ingresos cobrados del rango, saldo por cobrar, facturas y boletas aceptadas, comprobantes pendientes y rechazados.
- **Gráficos:** ventas por día (área, un solo tono, con detalle al pasar el cursor) e ingresos por medio de pago, ventas por tipo de comprobante y por sucursal, cada uno en barras horizontales de un solo tono, de mayor a menor y con el monto en cada barra.
- **Tablas:** productos más vendidos (cantidad e importe) y últimas 10 ventas.
- **Alertas accionables:** stock bajo el mínimo, turnos de caja abiertos demasiado tiempo, comprobantes con problemas, boletas sin resumen cerca del plazo de 7 días, devoluciones pendientes, bajas o resúmenes con problemas y certificado por vencer.
- **Estado de SUNAT según la API** (`GET /sunat/estado`, #199): se carga diferido y con caché de 5 minutos, así el panel no espera a la API.
- **Caché** por empresa, sucursal y rango.
- **Ajuste de color:** `--chart-1` en modo oscuro pasó a un azul más claro (#2b7fff): el anterior no llegaba a contraste 3:1 sobre el fondo oscuro (comprobado con el validador de paletas).

**Configurable** (Preferencias › Panel): segundos de caché (0 = sin caché), días del gráfico diario, cantidad de productos en el ranking, horas para avisar de una caja abierta y mostrar u ocultar el estado de SUNAT.

**Verificación:** 254/254 pruebas (4 nuevas: agregados y exclusión de anuladas, preferencias y caché, restricción por sucursal, alertas). Contra MySQL, las cifras del panel coinciden con una consulta de control (15 ventas, S/ 3 308.00 del 1 al 15/11). **Revisión visual pendiente** (Chrome no estuvo disponible).

## Fase 9b: reportes locales con exportación

**Qué hace** (`app/Domain/Reports`):
- **Ocho reportes** declarativos: cada clase define sus filtros y columnas, y la pantalla, la vista previa, el Excel y el PDF se arman solos. Agregar uno es crear la clase y listarla en `ReportRegistry`.

| Reporte | Contenido | Permiso extra |
|---|---|---|
| Ventas | Cada venta con comprobante, cliente, vendedor, importes y saldo; filtros de tipo, estado y vendedor | — |
| Productos vendidos y margen | Cantidad, valor de venta, costo de salida del kardex y margen; más o menos vendidos | — |
| Cobros por medio de pago | Cada pago con venta, cliente, medio y usuario | — |
| Clientes: compras y deuda | Compras del rango, saldo y antigüedad de la deuda por tramos (por cuota si hay cuotas) | — |
| Stock valorizado | Stock por almacén al costo promedio; «solo bajo mínimo» | `inventory.view` |
| Kardex | Movimientos con saldo y costo promedio; filtro por código y tipo | `inventory.view` |
| Turnos de caja | Apertura, cierre, esperado, contado y diferencia | `cash.view.all` |
| Comprobantes electrónicos | Importes por tipo de operación, estado y respuesta SUNAT | `billing.view` |

- Todos piden `reports.view`. La sucursal se elige libremente con `reports.view.all_branches`; sin ese permiso se usa la del usuario. Los valores de filtro que no están en las opciones se ignoran.
- **Vista previa** con las primeras filas y totales (si caben todas).
- **Exportación en cola** (`GenerateReportJob`, `report_exports`) con los filtros exactos de la pantalla:
  - Excel por streaming (openspout): encabezado con empresa y filtros, formatos numéricos y fila de totales.
  - PDF (dompdf, con subconjunto de fuentes: 24 KB en vez de 879 KB) con tope de filas; si lo supera, la exportación queda en «error» con un mensaje que sugiere Excel.
  - La lista de exportaciones se refresca sola mientras haya alguna en proceso. Solo quien pidió el archivo puede descargarlo.
- **Limpieza:** `reports:prune` (diario, 03:00) borra archivos y registros vencidos.
- Librerías instaladas según 06-arquitectura: `openspout/openspout` 5 y `barryvdh/laravel-dompdf` 3.

**Configurable** (Preferencias › Reportes): filas de la vista previa, máximo de filas en PDF, rango máximo de fechas (0 = sin límite), días de conservación de los archivos y tramos de antigüedad de la deuda (p. ej. `30,60,90`).

**Verificación:**
- 263/263 pruebas (9 nuevas: permisos, filtros y totales, margen con costo del kardex, tramos de deuda configurables, Excel leído de vuelta, descarga solo del dueño, PDF y su tope, formato y rango inválidos, limpieza).
- **Criterio de aceptación de 50 000 filas:** kardex de 50 000 movimientos en MySQL (dentro de una transacción revertida) exportado a Excel en 18 s con un pico de 54 MB (52 MB antes de empezar), bajo un límite de 128 MB.
- Punta a punta contra el servidor local: los 8 reportes responden; exportaciones a Excel y PDF por la cola real y descarga con nombre y firma de archivo correctos. Los totales cuadran con el panel (productos S/ 3 308.00; saldo de clientes S/ 2 371.80).
- **Revisión visual pendiente** (pantallas y PDF).

## Fase 9c: reportes fiscales de la API y ZIP contable

**Qué hace** (Reportes › Reportes fiscales de la API; `Domain/Reports/Fiscal`):
- **Ocho reportes de la API**, con las rutas y parámetros exactos de la colección (`FiscalReportCatalog`): Registro de Ventas (#217, #224, #225: `tipos[]` y `estado_sunat`), ventas consolidado (#218), notas (#219), cobranzas (#220), documentos internos (#221), por cliente (#222: `client_num_doc`), por sucursal (#223) y paquete contable ZIP (#205: `documentos`).
- **Consulta en pantalla:** la colección no trae ejemplos de respuesta, así que el JSON se muestra tal cual con un visor genérico (listas de objetos como tabla, objetos como pares clave-valor). No se interpreta ni se inventa ningún campo. Solo se llama a la API cuando el usuario pulsa «Consultar», no al abrir la página.
- **Archivos por la cola:** Registro de Ventas en Excel o PDF (`formato`, el único reporte que la colección documenta con archivo) y ZIP contable. Se guardan en las mismas exportaciones que los reportes locales (`report_exports`, prefijo `api:`) y se descargan directo a disco (`SunatApiClient::downloadToFile`, tiempo límite propio de 300 s), sin cargar el archivo en memoria. Si la API responde con error, la exportación queda en «error» con su mensaje.
- **Validación previa:** fechas obligatorias, rango máximo (preferencia), DNI o RUC del cliente, tipos y estados de la lista documentada, valores de `documentos` configurados. Nada inválido llega a la API.
- **Privacidad:** el log de llamadas registra solo la ruta, nunca el documento del cliente.
- Simulador: endpoints `/reportes/*` y `/comprobantes/exportar-zip` con respuestas plausibles, solo para probar la interfaz.

**Configurable:** «Valores de documentos para el ZIP contable» (Preferencias › Reportes). La colección solo muestra `facturas`; se agregan otros cuando el proveedor los confirme.

**Corrección transversal: límites de peticiones por ruta.** `throttle:N,M` de Laravel usaba un solo contador por usuario para todas las rutas: consultar reportes consumía el cupo de exportar, y buscar en el POS el de anular. Nuevo middleware `ThrottlePerRoute` (alias `throttle`): cada ruta tiene su contador. Los limitadores con nombre (login, 2FA) siguen igual; lo verifican las pruebas de Fortify.

**Verificación:**
- 268/268 pruebas (5 nuevas: parámetros exactos enviados a la API, validación sin llamadas, Excel y ZIP por la cola, error de la API reflejado en la exportación, contador por ruta).
- Punta a punta contra el simulador: los 7 reportes JSON responden; Excel, PDF y ZIP se descargan con su firma correcta.

**Incidente en la demo (resuelto):** durante la prueba se ejecutó `php artisan cache:clear`, que borra el estado del simulador (vive en la caché). Se reconstruyó desde la base local (sucursales, series con su último número, comprobantes y lotes). Después, el comprobante pendiente se aceptó y las emisiones nuevas siguieron la numeración (B001-878, F001-131). **No usar `cache:clear` en la demo**; para limpiar los límites, `php artisan cache:forget` con la clave concreta.

**Pendiente para validar con el proveedor:** forma de las respuestas JSON de `/reportes/*`, valores admitidos de `documentos` en el ZIP y si `formato=pdf|json` aplica a otros reportes.

## Fase 10a–10c: pruebas integrales

### Seguridad (matriz de 11 §3)

| Caso | Cómo se probó | Resultado |
|---|---|---|
| Aislamiento entre empresas en **todas** las rutas | `RouteSecurityTest`: el administrador de otra empresa (todos los permisos) recorre las 69 combinaciones ruta + método con parámetros usando IDs de la víctima; huella de todas las tablas de la víctima antes y después de cada petición | Ningún dato visible, ninguna modificación |
| Filtros con IDs ajenos en listados | Todas las pantallas sin parámetros con `sucursal`, `customer_id`, `warehouse_id`… de la víctima | Sin fugas |
| Secretos en respuestas | El administrador de la víctima recorre todas las pantallas: no aparecen API KEY, API SECRET (ni cifrado), token del webhook ni su hash, hashes de contraseña, ni props prohibidas | Sin fugas |
| ¿La prueba detecta fallos? | Se inyectaron a propósito dos fallos (ver una venta sin el filtro de empresa; exponer el secret en Integración) | Ambos detectados; código restaurado |
| Parámetros hostiles (orden, página, fechas, HTML, `%` masivo) | Todas las pantallas | **Encontró 2 errores 500** (ver abajo); corregidos |
| Logs | Se escucha cada mensaje registrado durante emisión, error 401, subida de certificado, webhook y cambio de credenciales | Sin key, secret, contraseña del certificado, token ni cabeceras |
| Subidas maliciosas | Imágenes: PHP disfrazado de .jpg, SVG con script, .exe, doble extensión, HTML, tamaño y dimensiones excesivos → rechazados; la válida se guarda con nombre aleatorio. Certificados: .php, doble extensión, .exe, tamaño → rechazados sin llamar a la API; el válido no deja archivo ni contraseña en el sistema | Correcto |
| CSRF (contra el servidor real: las pruebas automáticas lo desactivan) | POST sin token o con token falso a crear, anular, webhook de config y logout | 419 en todos; con token válido pasa; el webhook (excluido) responde 401 con token inválido |
| Cookies | Sesión `HttpOnly` + `SameSite=Lax`; `XSRF-TOKEN` legible por diseño | `Secure` pendiente para producción (HTTPS, Fase 11) |
| Frontend | `dangerouslySetInnerHTML` solo en el QR de 2FA (SVG del servidor) y en `chart.tsx` (estilos de configuración); `localStorage` solo guarda el tema | Aceptable |
| Dependencias | `composer audit` y `npm audit` | 0 vulnerabilidades (2 paquetes abandonados de desarrollo: `dragon-code/*`) |

**Errores corregidos por estas pruebas:**
- **Fechas imposibles → error 500.** `2026-13-45` pasaba la expresión regular y `Carbon::parse` fallaba (panel y reportes). En los listados de ventas y comprobantes la fecha llegaba sin validar a SQL. Nuevo `App\Support\Dates::strict()` (con `checkdate`) en los cuatro sitios.

### Concurrencia en MySQL real

Procesos PHP paralelos con una barrera de tiempo (todos llegan antes y actúan al mismo instante), en una base aparte (`db_sistema_ventas_conc`) para no tocar la demo:

| Escenario | Resultado |
|---|---|
| 2 cajeros, la última unidad | **Encontró un interbloqueo** (MySQL 1213 → error 500 en el POS). Tras la corrección: 1 venta y 1 «Stock insuficiente… disponible 0» |
| 10 procesos por 1 unidad | 1 venta y 9 rechazos con el mensaje correcto |
| 50 ventas simultáneas | 50/50; números 1–53 sin duplicados ni huecos |
| 6 usuarios abren la misma caja | 1 turno y 5 «ya tiene un turno abierto» |
| Invariante del kardex | stock = saldo del último movimiento = suma de movimientos, en ambos productos |

**Corrección del interbloqueo.** Ventas, ajustes y transferencias numeraban con `SELECT MAX(...) FOR UPDATE`. En InnoDB eso toma un bloqueo de hueco: dos transacciones lo obtienen a la vez y luego chocan al insertar, así que cualquier par de ventas simultáneas podía fallar. Nuevo contador por empresa en su propia fila (`company_sequences`, `SequenceService`): bloqueo de registro sin huecos, que arranca desde el máximo ya usado. Además, la transacción de venta se reintenta hasta 3 veces solo ante errores de concurrencia.

**Nuevo comando `inventory:verify`:** comprueba la invariante del kardex en todas las empresas; solo informa y sale con error si algo no cuadra. Programado a diario (02:45). Demo: 3 saldos consistentes; base de concurrencia: 5.

### Recuperación (ensayo)

- **Hueco corregido:** si el registro de un archivo existía pero el archivo se había borrado del disco, la descarga respondía «La API no entregó el archivo» sin intentar recuperarlo.
- **Nuevo `FileRecoveryService`:** detecta archivos faltantes, no registrados o alterados (sha256 distinto); los vuelve a descargar de la API y, si el CDR sigue faltando, lo pide a SUNAT (`consultar-cdr`). Lo usan el botón de descarga y el comando `billing:recover-files` (`--company`, `--since`, `--dry-run`; programado a diario, 02:30). Solo exige archivos a comprobantes que SUNAT aceptó alguna vez, y no exige CDR propio a las boletas del resumen diario (su CDR es el del resumen).
- **Ensayo en la demo**, con respaldo previo de los 49 archivos: se borraron 3 XML y 2 PDF y se corrompió un CDR. El `--dry-run` los detectó (6) sin tocar nada, la recuperación los repuso (6/6) y la segunda pasada encontró 0.
- La primera pasada (antes de dañar nada) llevó a corregir el criterio. Pedía archivos a la boleta B001-876, que fue anulada sin haber sido aceptada, y CDR a las boletas del resumen: el simulador los entregó, pero con la API real habría sido un falso «sin recuperar» diario. Corregido y cubierto por una prueba.

**Verificación:** 280/280 pruebas (12 nuevas en 10a–10c), PHPStan nivel 7 y Pint en verde.

**Pendiente de la Fase 10:**
- **Cobertura ≥ 80 %:** no se puede medir; esta instalación de PHP no tiene xdebug ni pcov.
- **E2E del POS en navegador:** Chrome no estuvo disponible. El flujo completo ya se probó por HTTP en fases anteriores.
- **Reconciliación desde la API si se pierde la base:** no existe un listado documentado por rango que permita reconstruir.

## Fase 11: optimización y despliegue

### Rendimiento con 100 000 ventas

- **Base de carga** `db_sistema_ventas_conc`: 100 000 ventas con ítems, pagos y comprobantes, y 2 000 clientes en 12 meses (clonadas de ventas reales, 68 s).
- **Medición sobre todas las pantallas** (`perf_measure` y `perf_rr`, en el scratchpad). Hallazgos:
  1. **Sin OPcache**, cada petición recompila el framework: piso de ~440 ms en cualquier pantalla. Con OPcache, ~130 ms (máquina sin carga). En producción es obligatorio (`docs/despliegue.md`).
  2. **Panel:** el optimizador elegía el índice `(company_id, sale_number)` y leía ~46 000 filas por consulta. Índices de cobertura (`sales_dash_cover`, `payments_dash_cover`, `sale_items_top_cover`, `edocs_status_cover`) forzados en las agregaciones (solo MySQL). Mes en curso: ~12 ms por consulta. Un año: 0,2–1 s por consulta; aceptable con el caché de 60 s.
  3. **Reporte de ventas:** calculaba la lista de vendedores 3 veces por petición con un `DISTINCT` sobre todas las ventas. Ahora son los miembros de la empresa, calculados una vez.
  4. **Búsquedas** (ventas y comprobantes): un `OR` entre columnas impedía usar índices. Nuevo `App\Support\FastListing::search()`: cada criterio es una rama con su índice, unidas con `UNION`. La búsqueda de comprobantes ahora es: serie y número exactos, documento y nombre por prefijo, nombre contenido a través de los clientes registrados. Conteo de una búsqueda de 50 000 coincidencias: de 1 049 a 202 ms.
  5. **Paginación profunda:** `FastListing::paginate()` pagina primero las claves (índice) y luego trae las 15 filas («join diferido»). Página 2000: de 172 a 13 ms de SQL.
- **Resultado con la máquina en uso** (un piso de ~325 ms por otros programas y una sesión de `npm run dev` abierta): los listados agregan entre −40 y +160 ms sobre el piso; las búsquedas realistas, ~0.
- **Criterio «p95 < 300 ms»: no verificable en este equipo.** El piso de la máquina ya lo supera. Hay que repetir la medición en el servidor de staging con OPcache y PHP-FPM.

### Seguridad

- **`SecurityHeaders`:** CSP con nonce por petición para los scripts (el script en línea de la plantilla lo lleva; los estilos admiten `'unsafe-inline'`), `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, `COOP`, y HSTS solo por HTTPS. Configurable: `SECURITY_CSP=enforce|report-only|off`. Con `npm run dev` la CSP pasa a solo informar, porque el origen IPv6 de Vite no siempre es expresable.
- **Cookie `appearance`:** no va cifrada y se imprime en un script; ahora solo acepta `light`, `dark` o `system`. No era explotable (las comillas se escapaban), pero ya no depende de eso.
- **Rotación de `APP_KEY`:** comando `security:reencrypt`, probado con un control negativo (sin la clave anterior no se lee; tras volver a cifrar, sí).

### Respaldos y monitoreo

- **`backup:run`:** mysqldump transaccional comprimido + ZIP del disco privado + manifiesto (sha256 y filas por tabla); retención y copia a otro destino.
- **`backup:verify`:** restaura en una base temporal y compara tabla por tabla. Ensayo en la demo: 65 tablas y 64 archivos, verificado. Detecta un volcado alterado (hash) y filas faltantes (18 restauradas frente a 23 esperadas). La base temporal se borra siempre.
- **`/salud`** (token `HEALTH_TOKEN`): base de datos, caché, almacenamiento, cola (atasco y fallidos), latido del programador (nueva tarea cada minuto) y API SUNAT (no crítica). Devuelve 200 o 503.
- **Programado:** respaldo diario (01:30) y verificación semanal (domingos 04:00).

### Entorno y pruebas

- **SSR configurable** (`INERTIA_SSR_ENABLED`). Las pruebas ya no dependen de que haya un `npm run dev` abierto (`public/hot`): antes fallaban si lo había.
- **Cachés de producción** (`php artisan optimize`): se generan sin errores (no hay `env()` fuera de `config/`).
- **Guía `docs/despliegue.md`:** requisitos, `.env` de producción, pasos de despliegue, Supervisor y cron, Nginx con HTTPS, monitoreo, respaldos, rotación de clave, entornos y lista de verificación.

**Verificación:** 290/290 pruebas (10 nuevas: búsqueda y paginación, cabeceras, salud, rotación de clave), PHPStan nivel 7, Pint y lint en verde.

**Pendiente:**
- **p95 en staging:** ver arriba.
- **Cobertura de pruebas:** el clasificador de permisos bloqueó copiar `php_pcov.dll` a la carpeta de extensiones de PHP; el usuario puede hacerlo a mano.
- **Revisión visual de la CSP en un navegador:** sin Chrome disponible.


## Ajuste: edición completa de los datos de la empresa (15/11/2026)

A pedido del usuario, Configuración › Empresa permite editar todo lo que acepta `PUT /empresa` (colección, carpeta 02): razón social, nombre comercial, dirección, ubigeo, departamento, provincia, distrito, teléfonos, correos, **mensaje de agradecimiento**, **entorno** (beta o producción, con confirmación obligatoria para pasar a producción), régimen y categoría NRUS, **tasa de IGV forzada** y **credenciales GRE** (`client_id`/`client_secret`, que se envían a la API y nunca se guardan ni se registran).

- El RUC se muestra pero no se edita: identifica a la empresa y a su cuenta en la API.
- **Corrección:** el régimen tributario ahora va en su propio `PUT`, como indica la colección («NO usar para cambiar régimen tributario» en el `PUT` de datos). Antes se enviaba junto con los datos. La tasa forzada también va aparte, y cada `PUT` solo se envía si ese dato cambió.
- Cada paso se guarda en el sistema al confirmarlo la API; si uno falla, el mensaje dice qué quedó guardado.
- SUPUESTO: para quitar la tasa forzada se envía `igv_rate_override: null` (la colección muestra cómo fijarla, no cómo quitarla).
- 6 pruebas nuevas (296/296).

## Credenciales primero y primer contacto con la API real (15/11/2026)

- **Las credenciales mandan.** Al guardar la URL, la API KEY y el API SECRET se traen y aplican sin revisión los datos de esa cuenta: empresa (incluido el **RUC**), régimen, sucursales y series (`ConfigurationSyncService::syncAll`). Un RUC distinto ya no bloquea. Solo se rechaza si ese RUC ya es otra empresa de este sistema. Los correlativos nunca bajan.
- **Fase 1, hallazgo real:** `GET /series` informa la sucursal **anidada** (`"sucursal": {"id", "nombre", "cod_local"}`), no `sucursal_id`. El SUPUESTO de `ResponseMapper::series()` estaba mal y ninguna serie nueva encontraba su sucursal. La sincronización, que es todo o nada, no se aplicaba. Corregido y cubierto con una prueba con la forma real. Además, una serie sin sucursal resoluble ahora se omite en lugar de abortar todo.
- **Cuenta real conectada** (RUC 20161515648): 5 sucursales y 43 series sincronizadas (48 cambios aplicados), con respaldo previo. Las sucursales 0002 y 0004 («Sucursal Norte») no tienen series en la API.
- **Incidente:** `php artisan optimize:clear` (al comprobar las cachés de producción) también vacía la caché, y con ella el estado del simulador. Ya no afecta a esta empresa, que usa la API real.

## Emisión en tiempo real (15/11/2026)

- **Comportamiento real de la API** (verificado con B001-334): el POST registra y responde «enviado»; la API envía a SUNAT unos 2 s después, y el GET devuelve `"sunat": {"estado": "aceptado", "codigo": "0", ...}`.
- **Tiempo real** (`IssueDispatcher`): al confirmar una venta, nota o guía, el comprobante se envía en la misma petición, después del commit y sin cola. Luego se consulta cada `billing_realtime_poll_seconds` (2 s) hasta la respuesta de SUNAT o hasta `billing_realtime_wait_seconds` (15 s). Lo que quede pendiente lo sigue `billing:track`. Con `billing_realtime` desactivado se vuelve a usar la cola. Todo configurable en Preferencias › Facturación electrónica.
- **Protección nueva:** al consultar un comprobante ya numerado, si la API devuelve otra serie o número para ese ID, no se aplica, se marca «requiere revisión» y deja de consultarse. Antes se sobrescribían la serie y el número. Con los dos comprobantes emitidos en el simulador (IDs 28 y 29, que en la cuenta real son otros documentos) habría ocurrido.
- `ResponseMapper::document()` también lee el total anidado (`totales.total`).
- **Corrección de datos:** B001-334 quedó aceptada. F001-131 y B001-878, emitidas en el simulador, quedaron en «requiere revisión» con su explicación en la bitácora.
- `php artisan dev` también levanta `schedule:work` (antes no corría el programador, así que los pendientes nunca se consultaban).
- 4 pruebas nuevas (`RealtimeIssueTest`): 303/303.

## Administrador: vender en todas las sucursales (16/11/2026)

- **Causa:** el Administrador tenía los 41 permisos, pero no podía cobrar. Estaba asignado solo a las sucursales 0000 y 0001, las cajas de ambas tenían el turno abierto de otro usuario (cajero y supervisor) y una caja admite un solo turno a la vez. Sin turno, el POS no cobra (`sales_require_cash_session`).
- **Permiso nuevo `sales.all_branches`** («Vender y abrir caja en todas las sucursales»): quien lo tiene no queda limitado por su asignación de sucursales (`EstablishmentAccess`). El Administrador lo recibe automáticamente (tiene todo el catálogo) y se puede dar a otros roles desde Administración › Roles.
- **Datos:** roles sincronizados (`PermissionSeeder`) y caja «Caja Administración» creada en la sucursal 0000.
- La emisión en tiempo real funcionaba: B001-334, FC90-2, B001-335 y F001-996 aceptados.
- 2 pruebas nuevas: 305/305.

## POS: el PDF del comprobante al instante (16/11/2026)

- **Al confirmar la venta** se muestra el PDF del comprobante en lugar del resumen. El resultado ya trae el comprobante emitido en tiempo real (`DocumentStatusPresenter`).
- **Barra flotante:**
  - tamaño (A4, A5, Ticket 80 mm, Ticket 58 mm; el predeterminado sale de la configuración);
  - Imprimir;
  - descargar PDF, XML y CDR (este último se habilita cuando SUNAT responde).
- **Aviso de estado** arriba: aceptado (verde), pendiente (ámbar, «puedes entregar el comprobante») o rechazado (rojo, con el mensaje de SUNAT). Mientras SUNAT no responde, se consulta `GET /comprobantes/{id}/estado` cada 3 s (máximo unos 2 min). Ese endpoint pregunta a la API como mucho una vez por intervalo.
- **PDF en línea:** `archivos/pdf_{formato}?inline=1` con `X-Frame-Options: SAMEORIGIN` y `frame-ancestors 'self'`: solo este sitio puede incrustarlo. La descarga normal sigue sin poder incrustarse (`DENY`). `SecurityHeaders` respeta la cabecera si la respuesta ya la define.
- La nota de venta (sin comprobante electrónico) mantiene el resumen anterior.
- **Corrección:** `consultar-cdr` (último recurso para el CDR) ya no se intenta en comprobantes que SUNAT nunca respondió.
- **Verificado con la cuenta real:** B001-335 aceptado; PDF en ticket de 80 mm y A4 en línea.
- 4 pruebas nuevas: 309/309.
- **Revisión visual pendiente** (sin navegador disponible).

## Envío a SUNAT elegido al cobrar (16/11/2026)

- **Diálogo de cobro del POS:** sección «Envío a SUNAT», como la colección.
  - Boletas: **Envío individual** (automático), **Resumen diario** (`solo_registro: true`) o **Envío manual** (`enviar_automatico: false`).
  - Facturas: **Envío directo** (automático) o **Envío manual**.
- **Por defecto** se propone el modo de la empresa (automático, salvo que se configure otro). El resumen diario solo se acepta en boletas.
- **Un comprobante manual o en resumen** queda registrado en la API, con PDF y XML, listo para enviar. La vista previa muestra «Envío manual pendiente» o «En resumen diario», con la indicación de cómo se envía, y no consulta a SUNAT mientras espera.
- **Configurable:** «Elegir el envío a SUNAT al cobrar (POS)» (Preferencias › Facturación electrónica). Si está desactivado, se usa siempre el modo de la empresa.
- 6 pruebas nuevas: 315/315.

## Comprobantes: menú de acciones por fila (16/11/2026)

- **Columna «Acciones»** en el listado: menú con íconos, agrupado por secciones.
  - **Ver detalle.**
  - **Archivos:** PDF (submenú con A4, A5 y tickets de 80 y 58 mm), XML y CDR.
  - **SUNAT:** Enviar a SUNAT (manual pendiente), Emitir/reintentar, Consultar estado, Verificar en SUNAT, Recuperar CDR de SUNAT, Liberar para reenviar.
  - **Documentos:** Nota de crédito, Nota de débito, Corregir y reenviar, Registrar devolución de dinero.
  - **Anular:** comunicación de baja (facturas) o resumen de anulación (boletas). Abre el detalle con el diálogo de anulación ya abierto (`#anular`). También «Eliminar boleta», con confirmación.
- **Solo aparece lo que corresponde** al tipo, el estado y los permisos. Las reglas están en un único método (`ElectronicDocumentController::abilities`), compartido con el detalle.
- **Etiqueta «Envío manual» o «Resumen diario»** junto al estado de los comprobantes que esperan envío.
- 1 prueba nueva: 316/316.

## Rediseño visual del frontend (16/11/2026)

- **Sistema de diseño** (`resources/css/app.css`, un solo lugar):
  - primario **#3F37C9** (`oklch(0.452 0.215 275.8)`, 8,1:1 con texto blanco), el mismo en modo claro y oscuro (texto de botones siempre blanco);
  - neutros con un leve matiz índigo;
  - fondo general apenas gris, para que las tarjetas blancas se separen solo con sombra;
  - sombras suaves como tokens (`shadow-soft`, `shadow-soft-md`);
  - paleta de gráficos validada con el validador de dataviz (contraste ≥ 3:1 y separación para daltonismo) en claro y oscuro.
- **Componentes base (shadcn/ui):**
  - campos, select, área de texto, casillas, radios, interruptor y toggle sin sombra (ni en *hover*), con borde sutil y fondo de tarjeta; el foco accesible se mantiene;
  - botones planos;
  - tarjetas sin borde, con sombra suave (en oscuro, un realce de 4 %);
  - separadores de tabla tenues;
  - cabecera sin línea divisoria.
- **Contenedores en las páginas:** 37 reemplazos de `rounded-lg border` por tarjetas sin borde o fondos tintados. Los estados vacíos ahora son una tarjeta con el ícono en el color primario.
- **Barras de desplazamiento:** finas y discretas en todo el sitio (Chrome, Edge y Firefox); invisibles en la barra lateral (utilidad `no-scrollbar`).
- **Tablas responsive** (`DataTable`, todos los listados):
  - columnas con prioridad (`meta.hideBelow`, o automática por posición);
  - botón **+/−** que despliega las columnas ocultas de la fila;
  - prioridades explícitas en comprobantes, ventas, productos y clientes;
  - nunca desbordan su contenedor.
- **Panel:**
  - indicadores con variación frente al periodo anterior (mismo número de días) y flecha de tendencia: ventas, ingresos, ticket promedio y por cobrar; además, hoy, semana y mes;
  - ventas por día con el periodo anterior superpuesto en línea punteada;
  - donas por tipo de comprobante, medio de pago y estado en SUNAT, con leyenda, montos y porcentajes (más de 5 categorías se agrupan en «Otros»);
  - actualización automática cada 60 s;
  - todo con datos reales: el backend agrega `previous` y `dailyPrevious`.
- **Vista del PDF en el celular:** los botones flotantes pasan abajo de la hoja.
- **Verificación:** 316/316 pruebas, PHPStan, lint, tipos y compilación; las 43 pantallas responden. **Revisión visual pendiente** (sin navegador disponible).
- **Selector de fecha único** (`components/shared/date-picker.tsx`): calendario de shadcn en un popover, en español, con formato dd/mm/aaaa, selectores de mes y año, botón «Hoy» y respeto de los límites mín./máx. Los filtros opcionales también tienen «Limpiar». Reemplaza los 18 `<Input type="date">` de 10 pantallas; entrega 'YYYY-MM-DD', así que el backend no cambió.
- **Imagen de producto opcional desde la creación:** el formulario de nuevo producto permite elegir una imagen (JPG, PNG o WebP de hasta 2 MB, con vista previa y opción de quitarla). Si se elige, queda como principal; si no, el producto se crea igual. Al editar se siguen gestionando hasta 6 imágenes. La búsqueda del POS devuelve la imagen principal, y el POS la muestra en los resultados y en el carrito (`ProductThumb`, con ícono neutro si no hay imagen).
- **URL base de la API libre por empresa:** el selector fijo pasó a ser un campo de texto con sugerencias. Se acepta cualquier URL HTTPS pública. Se rechazan, con un mensaje claro: la red interna (localhost, IPs privadas o reservadas, metadatos de la nube, hosts cuyo DNS resuelve a IPs privadas), las URL sin HTTPS, con usuario y clave o con parámetros, y los hosts que no existen. `SUNAT_API_ALLOWED_HOSTS` quedó vacío por defecto; con valor, restringe a esos hosts (endurecimiento opcional). El cliente de la API ya no sigue redirecciones, así que las credenciales no pueden desviarse a otro host.
- **Comprobantes por cuenta de la API** (17/11/2026): cada comprobante guarda el servidor de la API en que se emitió (`api_host`, columna nueva rellenada con la bitácora de cambios de credenciales). El listado y los conteos del panel muestran solo los de la cuenta conectada; al volver a conectar una cuenta anterior, sus comprobantes reaparecen. Cualquier consulta o acción en la API sobre un comprobante de otra cuenta se bloquea con un mensaje, y el seguimiento automático lo deja de consultar, porque su `api_id` no existe en el servidor nuevo. Prueba: `ApiAccountScopeTest`.
