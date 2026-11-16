# 05 · Módulo de configuración e integración de la API SUNAT

Corresponde a la sección 6 y a los entregables 14 a 17. Es el módulo del que dependen todos los demás.

## 1. Principios

1. **Cero `.env` por cliente.** El `.env` solo guarda la infraestructura del sistema (BD, `APP_KEY`, colas). Las credenciales, la URL base, el entorno, la empresa, las sucursales y las series viven en MySQL por empresa y se administran desde **Configuración**.
2. **La API es la fuente de verdad fiscal** de empresa, sucursales, series y correlativos. MySQL guarda una **réplica local con vínculo** (`api_id`) y metadatos locales (por ejemplo, la sucursal predeterminada o el almacén asociado).
3. **Nada se sobrescribe en silencio.** Toda sincronización calcula diferencias, las muestra y aplica solo lo que el usuario confirma.
4. **Los secretos no salen del backend.** Ni las props de Inertia, ni los logs, ni el navegador ven `api_secret`, la clave SOL, `client_secret` ni la contraseña del certificado.

## 2. Capacidades de la API para la configuración (verificadas)

| Necesidad del encargo | ¿La API lo permite? | Endpoint | Observación |
|---|---|---|---|
| Validar credenciales | ✅ indirectamente | `GET /empresa` (200 = válidas; 401 «Credenciales de API inválidas.» verificado) | No hay endpoint `/validar`. `GET /empresa` sirve además como primera sincronización |
| Probar la conexión | ✅ | `GET /api/health` (público) + `GET /sunat/estado` (con credenciales) | Distingue «API caída», «credenciales malas» y «SUNAT caída» |
| Ver la API key actual | ✅ | `GET /empresa/credenciales` | — |
| Rotar credenciales | ✅ | `POST /empresa/credenciales/regenerar` | Devuelve un par nuevo. El secret no se puede recuperar después (#1) |
| Recuperar credenciales perdidas | ✅ | `POST /credenciales/recuperar` y `/verificar` | Token de 64 caracteres por correo |
| Consultar empresa | ✅ | `GET /empresa` | Régimen, `tasa_igv_vigente`, plan, contadores y certificado |
| Actualizar empresa | ✅ | `PUT /empresa` | ruc, razón social, nombre comercial, dirección, ubigeo, teléfonos, correos, mensaje, webhook_url, entorno, client_id/secret GRE, tax_regime, nrus_categoria, igv_rate_override |
| Logo | ✅ | `POST /empresa/logo` | — |
| Certificado | ✅ | `POST /empresa/certificado` | — |
| Sucursales: listar, ver, crear, editar, eliminar | ✅ **CRUD completo** | `/sucursales` | `DELETE` solo sin comprobantes |
| Series: listar, ver, crear, activar/desactivar, eliminar, crear predeterminadas | ✅ | `/series`, `/series/init-defaults` | `PUT` documentado solo con `is_active` |
| Correlativos | ✅ **los administra la API** | `correlativo_inicial` al crear la serie; `correlativo` opcional al emitir | Ver §4 |
| Plan y cupo | ✅ | `GET /suscripcion`, `/suscripcion/uso`, `/planes` | — |
| Alta de empresa nueva | ✅ (público) | `POST /registro` | Opcional: asistente para clientes sin cuenta |

**No inventado:** ninguna de estas operaciones se supone; todas tienen al menos una solicitud en la colección. Lo que **no** está: validación «en seco» de un payload, un endpoint de detalle de certificado y el esquema del webhook.

## 3. Modelo de datos del módulo (resumen; detalle en 07)

```mermaid
erDiagram
  companies ||--|| api_integrations : "tiene"
  companies ||--|| company_settings : "tiene"
  companies ||--o{ establishments : "tiene"
  establishments ||--o{ document_series : "tiene"
  companies ||--o{ certificates : "historial"
  companies ||--o{ api_sync_logs : "auditoría"
  api_sync_logs ||--o{ api_sync_changes : "diferencias"
  companies ||--o{ api_connection_logs : "pruebas"
  establishments ||--o{ warehouses : "local"
  establishments ||--o{ cash_registers : "local"
```

- `api_integrations`: `company_id` (único), `base_url` (de una lista permitida), `api_key` (cifrado), `api_secret` (cifrado, `$hidden`), `api_key_last4`, `credential_version`, `status` (`sin_configurar`, `validando`, `conectada`, `credenciales_invalidas`, `error_conexion`, `suspendida`), `last_validated_at`, `last_error_code`, `last_error_message` (saneado), `webhook_token_hash`, `locked_until` (bloqueo durante la rotación).
- `establishments`: `api_id`, `cod_local`, `is_default`, `is_active`, `synced_at`, `sync_hash`.
- `document_series`: `api_id`, `establishment_id`, `document_type` (`01`, `03`, `07`, `08`, `09`, `31`, `20`, `40`, `04`), `affects_type` (para NC/ND: 01 o 03), `series` (`F001`…), `last_number` (réplica), `numbering_mode` (`api`, `local_reserved`), `is_default`, `is_active`, `synced_at`.

## 4. Correlativos: decisión de diseño

**Hecho verificado en la colección:** la API administra el correlativo de cada serie (`correlativo_inicial` en `POST /series` e `init-defaults`). Al emitir, `correlativo` es **opcional**: falta en casi todos los ejemplos y está presente en #46 (`601`) y en #84 (`701`, `702`). Se puede filtrar por `serie` + `correlativo` (#73).

**Problema:** si la conexión se corta después de que la API crea la factura pero antes de recibir la respuesta, el sistema no sabe si existe. Reintentar a ciegas puede **duplicar el comprobante**.

**Estrategia (en orden de preferencia, a confirmar en la Fase 1):**

| Modo | Cuándo | Mecanismo |
|---|---|---|
| **A. La API asigna + cabecera de idempotencia** (preferido) | Si la prueba P-IDEM-1 confirma la cabecera del «stack de idempotencia» (#335) | El sistema genera un `idempotency_key` (UUID v7) **antes** de llamar, lo guarda en `electronic_documents` y lo reenvía en cada reintento. La API devuelve el mismo documento. El número lo asigna la API y se guarda desde la respuesta |
| **B. Correlativo reservado en local y enviado explícito** (alternativa) | Si no existe idempotencia, o si P-CORR-1 confirma que la API rechaza duplicados | `DocumentNumberingService::reserve()` hace `SELECT … FOR UPDATE` sobre `document_series`, incrementa `last_number` y lo guarda en el documento **dentro de la misma transacción** que crea el `electronic_document`. Se envía `correlativo` explícito. Ante un timeout, se consulta `GET /{tipo}?serie=X&correlativo=N` (#73): si existe, se vincula; si no, se reenvía el mismo número. Requisito: **la serie es exclusiva del sistema** (se valida al sincronizar y se advierte si la API reporta un correlativo mayor) |
| C. La API asigna, sin idempotencia (último recurso) | Si ni A ni B son viables | Antes de reintentar se busca con `GET /{tipo}?fecha_desde=hoy&client_num_doc=…` y se compara total y número de ítems. Si hay ambigüedad, el documento queda en `requiere_revision` y lo decide una persona, **nunca un reintento automático** |

En todos los modos: la **sincronización de series** trae el último correlativo de la API y, si es mayor que la réplica local, la actualiza (nunca la baja). Un índice único `(company_id, document_type, series, number)` en `electronic_documents` impide duplicados en local.

## 5. Flujo obligatorio de configuración (pasos 1 a 9)

```mermaid
sequenceDiagram
  autonumber
  actor U as Administrador
  participant UI as React (Configuración)
  participant L as Laravel
  participant DB as MySQL
  participant API as API SUNAT PRO
  U->>UI: Ingresa API KEY + API SECRET (+ entorno/URL)
  UI->>L: POST /configuracion/integracion (CSRF, Inertia)
  L->>L: Valida formato, autoriza (settings.integration.manage)
  L->>API: GET /api/health (público)
  L->>API: GET /v1/empresa (X-Api-Key, X-Api-Secret)
  alt 401
    API-->>L: {"estado":"error","mensaje":"Credenciales de API inválidas."}
    L->>DB: api_connection_logs (resultado=credenciales_invalidas), sin guardar el secret
    L-->>UI: error de validación (sin eco del secret)
  else 200
    API-->>L: datos de empresa
    L->>DB: api_integrations (cifrado, status=conectada, last_validated_at)
    L->>DB: api_sync_logs (tipo=empresa, estado=borrador, payload sin secretos)
    L-->>UI: redirige a «Revisión de sincronización»
  end
  U->>UI: Paso 4–6: Consultar empresa / sucursales / series
  UI->>L: POST /configuracion/sincronizacion (alcance)
  L->>API: GET /empresa, GET /sucursales, GET /series
  L->>L: Calcula diferencias por entidad y campo
  L->>DB: api_sync_logs + api_sync_changes (pendientes)
  L-->>UI: Paso 7: tabla de diferencias (nuevo / modificado / solo local / sin cambios)
  U->>UI: Paso 8: confirma cambios (todos o selección)
  UI->>L: POST /configuracion/sincronizacion/{log}/aplicar
  L->>DB: Transacción: upsert companies/establishments/document_series, marca cambios aplicados
  L-->>UI: Paso 9: checklist completo, emisión habilitada
```

**Checklist de configuración completa** (`CompanyReadinessService`), requisito para habilitar la emisión:

1. Integración con `status = conectada` y validada hace menos de 24 h (si no, se revalida en segundo plano).
2. Empresa sincronizada (RUC, razón social, dirección fiscal, ubigeo, régimen, tasa de IGV).
3. Certificado cargado (metadato local o confirmado por `GET /empresa`).
4. Al menos una sucursal activa marcada como predeterminada.
5. Al menos una serie activa de factura o boleta (solo boleta si el régimen es `rus`) en la sucursal predeterminada.
6. Plan con cupo disponible (`GET /suscripcion/uso`).

La emisión se bloquea con un mensaje claro si falta algo; la venta se puede registrar igual y emitirse después (ver 08, flujo 13).

## 6. Consumo automático de la configuración (6.7)

`BillingContext` es un objeto de valor que se resuelve **una vez por operación** desde `CompanyContext` (empresa actual de la sesión) y el usuario o caja:

```text
BillingContext {
  company        ← companies (RUC, razón social…)
  integration    ← api_integrations (descifrado solo dentro de SunatApiClient)
  establishment  ← cash_session.establishment ?? user.default_establishment ?? company.default_establishment
  series(tipo)   ← document_series activa e is_default para (establishment, tipo)
  igvRate        ← company_settings.igv_rate (de tasa_igv_vigente)
  taxRegime      ← company_settings.tax_regime
  numberingMode  ← document_series.numbering_mode
}
```

El POS nunca pregunta RUC, sucursal, serie ni credenciales. Solo deja **cambiar la serie** entre las series activas de la sucursal de la caja, si el usuario tiene el permiso `billing.series.choose`.

## 7. Cliente HTTP con credenciales dinámicas

```text
app/Integrations/SunatApi/
  SunatApiClient.php            // Http::baseUrl($integration->base_url)->withHeaders([...])->timeout()->retry(sólo GET idempotentes)
  SunatApiClientFactory.php     // forCompany(Company): SunatApiClient   (lee api_integrations en el momento de ejecución)
  Resources/                    // CompanyResource, BranchResource, SeriesResource, InvoiceResource, ReceiptResource,
                                // CreditNoteResource, DebitNoteResource, DispatchGuideResource, SummaryResource,
                                // VoidingResource, CatalogResource, LookupResource, SubscriptionResource, StatusResource
  Payloads/                     // InvoicePayloadBuilder, ReceiptPayloadBuilder, NotePayloadBuilder, GuidePayloadBuilder
  Responses/ApiResponse.php     // normaliza {estado, mensaje, datos, meta, errores}
  Exceptions/                   // ApiAuthenticationException (401), ApiValidationException (422 + errores),
                                // ApiBusinessRuleException, ApiUnavailableException (timeouts/5xx), ApiQuotaException
  Support/SecretRedactor.php    // limpia cabeceras y campos sensibles antes de loguear
```

Reglas:

- Las credenciales se leen **al ejecutar** (en el job), nunca al despachar. Así una rotación no deja jobs encolados con credenciales viejas.
- Cada llamada registra en `document_logs` o `api_connection_logs`: método, ruta, código HTTP, duración y `request_id`. **Nunca** cabeceras ni los campos `api_secret`, `sol_pass`, `client_secret` o `contrasena_certificado`.
- `base_url` admite solo hosts de una lista permitida (`config/sunat_api.php`: `sunat.kodevo.es`, y el host local en desarrollo) para evitar SSRF.
- Timeouts: conexión 5 s y respuesta 30 s. Reintentos automáticos solo en GET; los POST de emisión se reintentan únicamente con la estrategia del §4.

## 8. Rotación de credenciales e integridad de operaciones pendientes (6.8)

1. El usuario pulsa «Regenerar credenciales» (permiso `settings.integration.rotate`) y confirma en un AlertDialog.
2. Se fija `api_integrations.locked_until = now()+2min`. El `SunatDispatchJob` revisa el bloqueo y, si está activo, se libera con `release(30)`.
3. Se espera a que no haya jobs `en_proceso` para esa empresa (contador en `electronic_documents.status = enviando`) o se agota el tiempo.
4. Se llama a `POST /empresa/credenciales/regenerar` y, **en la misma transacción**, se guarda el par nuevo, `credential_version+1` y el log.
5. Se valida con `GET /empresa`. Si falla (caso raro), se muestra un aviso crítico con el asistente de recuperación (`/credenciales/recuperar`).
6. Se libera el bloqueo y los jobs pendientes continúan con el par nuevo.

Si las credenciales se cambian a mano (un par nuevo pegado por el usuario), se valida **antes** de reemplazar el par vigente. Si la validación falla, el par anterior se mantiene.

## 9. Sincronización: cálculo de diferencias

| Entidad | Clave de emparejamiento | Campos comparados | Acciones posibles |
|---|---|---|---|
| Empresa | RUC | razón social, nombre comercial, dirección, ubigeo, departamento/provincia/distrito, teléfonos, correos, régimen, tasa de IGV, entorno, plan | Actualizar local · Mantener local (y opcionalmente **enviar** a la API con `PUT /empresa`) |
| Sucursal | `api_id` y, si falta, `cod_local` | nombre, dirección, ubigeo, es_principal, teléfono, email, estado | Importar · Actualizar · Marcar inactiva (si desapareció en la API) · Enviar a la API (`POST/PUT /sucursales`) |
| Serie | `api_id` y, si falta, `(tipo, serie)` | sucursal, correlativo, is_active | Importar · Actualizar (correlativo **solo hacia arriba**) · Desactivar · Crear en la API (`POST /series`) |

Cada diferencia se guarda en `api_sync_changes` (`entity`, `entity_key`, `field`, `local_value`, `remote_value`, `action`, `status`). Se aplican en una sola transacción y el log queda como auditoría consultable en **Historial de sincronizaciones**.

**Sincronización programada:** un job diario (`SyncCompanyConfigurationJob`) **solo detecta** diferencias y crea una notificación «Hay cambios en la API pendientes de revisar». No aplica cambios, salvo el correlativo de series, que sube automáticamente porque no hacerlo provocaría rechazos.

## 10. Interfaz: Configuración (pestañas)

Ruta `/configuracion`, layout con `Tabs` de shadcn/ui; cada pestaña es una sub-ruta de Inertia (`/configuracion/integracion`, …) para tener enlaces profundos y props diferidas.

| Pestaña | Contenido | Componentes shadcn/ui |
|---|---|---|
| 1. Integración API | Card «Credenciales»: Input API KEY (al editar muestra solo `••••1234`), Input type=password API SECRET (siempre vacío y write-only), Select de entorno/URL, Button «Validar y guardar». Card «Estado»: Badge de estado, última validación, último error (Alert destructive), Button «Probar conexión». Acciones: «Regenerar» (AlertDialog) y «Recuperar» (Dialog de 2 pasos) | Card, Input, Label, Select, Button, Badge, Alert, AlertDialog, Dialog, Tooltip, Sonner, Skeleton |
| 2. Datos de empresa | Formulario de solo lectura con «Editar» → Sheet. Régimen tributario (Select `general`, `rer`, `mype`, `rus` + categoría NRUS) con AlertDialog de impacto. Logo (subida y vista previa). «Consultar API» → diff | Card, Form, Input, Select, Separator, Sheet, AlertDialog, Avatar (logo) |
| 3. Sucursales | Data Table: cod_local, nombre, dirección, ubigeo, principal, predeterminada, estado, `api_id` y Badge «sincronizada / solo local / difiere». Acciones por fila (DropdownMenu): editar, marcar predeterminada, desactivar, eliminar en la API (solo sin comprobantes) | Table (TanStack), DropdownMenu, Dialog, Combobox (ubigeo), Switch, Badge |
| 4. Series | Data Table agrupada por sucursal: tipo, serie, correlativo actual, modo de numeración, predeterminada, activa. «Crear series» (Dialog con filas dinámicas y prefijos validados: F, B, FC/BC, FD/BD, T, V, R, P, L), «Crear predeterminadas (F001/B001)» | Table, Dialog, Select, Input, Switch, Badge, Tooltip |
| 5. Certificados | Estado (cargado, fecha de carga, vencimiento si se conoce), subida .pfx + contraseña (Input password) → proxy en streaming a la API; historial | Card, Input file, Progress, Alert, Table |
| 6. Sincronización | Botones por alcance (empresa, sucursales, series, todo); tabla de diferencias con Checkbox por fila; «Aplicar seleccionados»; historial de logs | Table, Checkbox, Badge, Accordion (detalle por entidad), Button |
| 7. Estado de conexión | Health de la API (checks), estado SUNAT (circuit), plan y uso (Progress), últimas pruebas | Card, Badge, Progress, Table, Chart (latencia, opcional) |

## 11. Aislamiento multiempresa (6.9)

- Toda tabla de negocio lleva `company_id` (FK, índice compuesto al inicio de cada índice).
- Trait `BelongsToCompany`: *global scope* por `CompanyContext::id()` + asignación automática al crear. Los jobs reciben `company_id` explícito y fijan el contexto (`CompanyContext::run($companyId, fn)`).
- `CompanyContext` se resuelve con un middleware `EnsureCompanyContext`: la empresa activa de la sesión **debe** pertenecer al usuario (`company_user`). Si no pertenece, 403.
- Policies: además del permiso, comprueban `$model->company_id === CompanyContext::id()`.
- Route model binding con scope (`->scopeBindings()` y resolución por `company_id`) para que `/ventas/{sale}` de otra empresa devuelva 404.
- Spatie Permission con **teams** (`team_id = company_id`): un usuario puede ser administrador en A y vendedor en B.
- Archivos (`document_files`, logos): disco privado con ruta `companies/{company_uuid}/…`, servidos solo por un controlador con autorización.
- Pruebas automáticas de aislamiento (11 §2) para cada recurso.
