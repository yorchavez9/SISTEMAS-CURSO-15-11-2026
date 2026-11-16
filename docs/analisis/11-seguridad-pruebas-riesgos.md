# 11 · Seguridad, confiabilidad, pruebas y riesgos

Corresponde a las secciones 11 y 15 y a los entregables 21, 22 y 23.

## 1. Estrategia de seguridad

| Tema | Medida |
|---|---|
| Autenticación | Starter kit (Fortify): sesión con cookie `HttpOnly`, `Secure` y `SameSite=Lax`; verificación de email; 2FA opcional (obligatorio para administradores en producción); límite de intentos de inicio de sesión; regeneración de la sesión |
| Autorización | Spatie Permission (teams = empresa) + Policies con comprobación de `company_id` + middleware `can:`; la UI oculta lo que el backend ya bloquea |
| Protección de credenciales | `api_key` y `api_secret` con cast `encrypted` (AES-256-CBC con `APP_KEY`); `api_secret` en `$hidden`; se leen solo dentro de `SunatApiClientFactory`; el formulario es *write-only* (vacío = mantener); `APP_PREVIOUS_KEYS` para rotar `APP_KEY` sin perder datos |
| Props de Inertia | Lista blanca en `HandleInertiaRequests` y Resources/DTO por página; prueba automática que recorre las props de cada página y falla si aparece `api_secret`, `sol_pass`, `client_secret` o `password` |
| Navegador | Nada sensible en `localStorage`/`sessionStorage` (solo preferencias de la UI) |
| Logs | `SecretRedactor` en el cliente HTTP y en el contexto de los logs; `Log::shareContext` sin cabeceras; no se loguean bodies de `POST /registro`, `/empresa/certificado`, `/sire/activar` ni de `/credenciales/*` |
| Certificados | El .pfx y su contraseña pasan en streaming a la API y no se guardan (ni en disco ni en BD); solo metadatos |
| Multiempresa | `BelongsToCompany` (global scope), `EnsureCompanyContext`, Policies, binding con scope, rutas de archivos por empresa y pruebas de aislamiento por recurso |
| CSRF | Protección nativa de Laravel + Inertia (cookie `XSRF-TOKEN`); el webhook se excluye de CSRF y se autentica con token por empresa (hash en BD) + IP permitida opcional + límite de tasa |
| Inyección SQL | Eloquent y Query Builder con bindings; prohibido `DB::raw` con entrada del usuario; columnas de orden en lista blanca |
| XSS | React escapa por defecto; prohibido `dangerouslySetInnerHTML`; CSP básica (`default-src 'self'`) |
| Subida de archivos | Validación de MIME y extensión, tamaño máximo, nombre aleatorio y disco privado fuera de `public/` |
| SSRF | `base_url` limitado a la lista blanca de `config/sunat_api.php` |
| Concurrencia | Bloqueos de fila (07 §8), jobs únicos, compare-and-set de estados e índices únicos |
| Transacciones | Cada caso de uso es un `DB::transaction` y los jobs se despachan `afterCommit` |
| Auditoría | activity_log, document_logs, api_sync_logs, api_connection_logs (07) |
| Errores | Excepciones de dominio con mensajes para el usuario; en producción `APP_DEBUG=false`; ids de correlación en los logs |
| Respaldos | Volcado diario de MySQL (retención de 30 días) + copia diaria del disco privado (XML, CDR y PDF son prueba fiscal: SUNAT exige conservarlos) + prueba de restauración mensual |
| Recuperación | Si se pierden archivos locales, se vuelven a descargar desde la API (`/xml`, `/cdr`, `/pdf`) o desde SUNAT (`/consultar-cdr`). Si se pierde la BD, la conciliación (`GET /{tipo}` por rango) reconstruye el estado de los comprobantes |
| Dependencias | `composer audit` y `npm audit` en CI |

## 2. Confiabilidad: emisión sin duplicados y con trazabilidad

**Garantías:**

1. **Un comprobante por venta y tipo:** UNIQUE(`company_id`, `idempotency_key`) y la relación venta → documento.
2. **Un solo job activo por documento:** `ShouldBeUnique` con `uniqueId = document id` + compare-and-set `por_emitir|incierto → enviando`.
3. **Ningún reintento a ciegas de un POST:** ante timeout o 5xx el documento pasa a `incierto`, nunca a `por_emitir` directamente.
4. **Reconciliación** (`ReconcileDocumentsJob`) para `incierto`:
   - Modo A: se reintenta el POST con el **mismo** `idempotency_key` (si la API lo soporta, devuelve el original).
   - Modo B: `GET /{tipo}?serie=&correlativo=` (#73): si existe → se vincula el `api_id`; si no → se reenvía con el **mismo** número.
   - Modo C: búsqueda por fecha, cliente y total; si hay ambigüedad → `requiere_revision` (decisión humana).
5. **Reintentos controlados:** errores transitorios (timeout, 5xx, `sunat/estado` con circuito `open`) usan backoff exponencial con jitter (1, 2, 5, 15, 30, 60 min…) hasta 24 h, y luego alerta. Errores permanentes (422, reglas de negocio) no se reintentan.
6. **Pausa por SUNAT caída:** si `GET /sunat/estado` dice `disponible=false`, la cola de envío de esa empresa se pausa (`RateLimiter` + `release`) y el POS sigue vendiendo (los documentos quedan `por_emitir`).
7. **Respuestas tardías:** el polling y el webhook actualizan el estado aunque el usuario ya no esté en la pantalla; el estado `aceptado` es terminal (un webhook atrasado de `enviado` no lo pisa: transiciones validadas por una máquina de estados).
8. **Trazabilidad:** cada intento, respuesta y transición queda en `document_logs` y `document_responses` (inmutables).
9. **Plazos fiscales:** un job diario alerta de boletas sin RC cerca de los 7 días, comprobantes `incierto` o `requiere_revision` de más de 1 h y anulaciones pendientes.

## 3. Estrategia de pruebas

| Nivel | Herramienta | Alcance |
|---|---|---|
| Unitarias | Pest | `SaleCalculator` (golden files a partir de los ejemplos #46–#63, #85–#92), validadores (RUC, DNI, prefijos de serie), máquina de estados del documento, cálculo de diferencias de sincronización, `VoidingService::plan()` |
| Funcionales (feature) | Pest + Inertia testing (`assertInertia`) | Controladores, Form Requests, Policies, props sin secretos |
| Integración con la API | `Http::fake()` con **fixtures reales** capturados en beta (Fase 1) | Cliente, builders de payload (snapshot del JSON enviado frente al ejemplo de Postman), mapeo de respuestas y errores 401/422/5xx/timeout |
| Contrato (opcional, manual o en CI nocturno) | Suite contra el entorno beta de la API con una empresa de prueba | Detecta cambios en la API |
| Concurrencia | Pruebas con procesos paralelos (`pcntl`, o jobs en paralelo en MySQL real) | Reserva de correlativos, stock, caja única |
| Seguridad | Pest + revisión | Aislamiento entre empresas, CSRF, permisos, redacción de logs, props |
| Frontend | Vitest (calculador espejo, utilidades) | Que la UI y el backend den los mismos totales |
| E2E (opcional) | Playwright | Flujo de venta completo en el POS |

### Casos y criterios de aceptación por proceso

| Proceso | Casos | Criterio de aceptación |
|---|---|---|
| Configuración de credenciales | Válidas, inválidas (401), API caída (timeout), formulario vacío al editar | Con 401 no se persiste nada; el secret nunca aparece en la respuesta Inertia; con timeout el estado es `error_conexion` |
| Validación de key/secret | Prueba de conexión con health ok y SUNAT caída | Muestra tres estados distintos y los registra en `api_connection_logs` |
| Sincronización de empresa | Sin cambios, con cambios, RUC distinto | Ningún cambio sin confirmar; un RUC distinto bloquea; log aplicado con su detalle |
| Sincronización de sucursales | Nueva en la API, modificada, solo local, desaparecida | Acciones correctas y transacción atómica |
| Sincronización de series | Correlativo de la API mayor o menor que el local | Solo sube; nunca baja |
| Aislamiento entre empresas | El usuario de A pide recursos de B (venta, comprobante, archivo, configuración) | 404/403 en el 100 % de los recursos (prueba paramétrica sobre todas las rutas) |
| Clientes | Consulta encontrada o no encontrada; RUC con dígito inválido; duplicado | Mensajes correctos; sin duplicados |
| Productos | Código y barras duplicados; eliminación con movimientos | Bloqueo correcto |
| Cálculos de venta | Gravada, exonerada, inafecta, gratuita, ICBPER, descuentos de línea y globales, crédito con cuotas, tasa por `igv_rate_override` | El total local es igual al total de la API en los fixtures (diferencia 0.00) |
| Inventario | Venta, NC de devolución, anulación, ajuste, transferencia, stock negativo según la política | Saldo del kardex = `product_stocks.quantity` (invariante verificado) |
| Caja | Apertura doble, cierre con diferencia, venta sin caja | Restricciones y diferencias correctas |
| Emisión de facturas y boletas | Éxito, 422, timeout en modo A/B/C, cupo agotado | Ningún duplicado; estados correctos |
| Emisión de notas | NC por motivo (01, 06, 07), ND, sobre boleta y en USD | Validaciones; stock y caja según el motivo |
| Envío a SUNAT | Automático, manual, resumen diario | Transiciones correctas; estado del RC por boleta |
| Descarga de documentos | XML, CDR y PDF; CDR inexistente → consultar-cdr | Archivos con sha256 y servidos solo a la empresa dueña |
| Rechazos | Corrección con PUT → aceptado; boleta eliminada | `revision` incrementado; log completo |
| Reintentos | 5 timeouts seguidos; SUNAT con circuito `open` | Backoff; ningún POST duplicado; pausa y reanudación |
| Concurrencia | 50 ventas simultáneas en la misma serie (modo B); 2 cajeros con el último ítem en stock | Correlativos sin huecos ni duplicados; stock nunca negativo (si la política lo bloquea) |
| Seguridad | Props, logs, CSRF, inyección en orden y filtros, subida de archivos maliciosos | Ningún secreto expuesto; peticiones rechazadas |

### Pruebas de verificación de la API (Fase 1, obligatorias antes de codificar la integración)

| ID | Prueba | Pregunta que responde |
|---|---|---|
| P-RESP-1 | Ejecutar en beta las rutas ✅ y guardar las respuestas | Estructura real de `datos` (G-1) |
| P-IDEM-1 | Repetir un `POST /facturas` con una cabecera `Idempotency-Key` | ¿Existe idempotencia? (G-3) |
| P-CORR-1 | `POST /facturas` con un correlativo ya usado; luego sin correlativo | ¿Rechaza duplicados? ¿Avanza el contador? (G-11) |
| P-ERR-1 | Payloads inválidos, documento aceptado + PUT, cupo agotado | Códigos HTTP y mensajes (G-8) |
| P-WH-1 | Configurar `webhook_url` hacia un receptor de pruebas | Eventos, payload y firma (G-4) |
| P-PDF-1 | `format` frente a `formato` | I-1 |
| P-EMP-1 | `GET /empresa` completo | Campos de régimen, IGV y certificado (G-9, G-10) |

## 4. Riesgos técnicos

| ID | Riesgo | Prob. | Impacto | Mitigación |
|---|---|---|---|---|
| R1 | Respuestas de la API sin documentar (G-1) | Alta | Alto | Fase 1 con fixtures; mapeo tolerante; contrato en CI |
| R2 | Comprobantes duplicados por timeouts (G-3) | Media | Crítico | Modos A/B/C; reconciliación; estado `incierto` |
| R3 | Diferencias de redondeo entre la venta y el comprobante | Media | Alto | `brick/math`; golden files; `totals_mismatch` + alerta |
| R4 | Cambios en la tasa de IGV (Ley 31556 y sus prórrogas) o en el régimen | Media | Alto | La tasa sale siempre de `tasa_igv_vigente`; nada fijo en el código |
| R5 | Uso de las mismas series desde otro canal (panel de la API) | Media | Alto (modo B) | Series exclusivas; sincronización que detecta saltos; o modo A |
| R6 | Indisponibilidad de SUNAT o de la API | Media | Medio | Cola, circuito, venta desacoplada de la emisión |
| R7 | Plazos de RC y RA vencidos | Baja | Alto | Jobs programados + alertas desde el día 5 |
| R8 | Fuga de credenciales | Baja | Crítico | Cifrado, *write-only*, redacción de logs, pruebas de props, rotación |
| R9 | Fuga de datos entre empresas | Baja | Crítico | Scopes, policies, pruebas paramétricas |
| R10 | Cupo del plan agotado a mitad de mes | Media | Medio | `GET /suscripcion/uso` en caché + aviso al 80 % + estado `bloqueado_cupo` |
| R11 | Certificado vencido | Media | Alto | Metadato de vencimiento + alertas a 30, 15 y 7 días |
| R12 | Inconsistencias de la colección (I-1…I-19) | Alta | Bajo/medio | Confirmación con el proveedor; encapsularlas en el cliente |
| R13 | Laragon/Windows en desarrollo frente a Linux en producción (colas, rutas, cron) | Media | Medio | Driver `database` en desarrollo; Docker o Linux en staging; rutas con `Storage` |
| R14 | Bloqueos (deadlocks) en stock con mucha concurrencia | Baja | Medio | Orden determinista de bloqueo y reintento del deadlock (`DB::transaction(..., 3)`) |
