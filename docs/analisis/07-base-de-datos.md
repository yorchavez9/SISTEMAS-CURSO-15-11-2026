# 07 · Diseño de base de datos MySQL

Corresponde a la sección 9 y a los entregables 9 y 10.

## 0. Convenciones globales

- Motor InnoDB, `utf8mb4_unicode_ci`, PK `id BIGINT UNSIGNED AUTO_INCREMENT`. Las entidades expuestas en URL públicas (empresa, archivos) llevan además `uuid CHAR(36)` único.
- `company_id BIGINT UNSIGNED NOT NULL` en **toda** tabla de negocio, con FK a `companies` y como **primera columna de los índices compuestos**.
- Importes `DECIMAL(14,2)`; precios y valores unitarios `DECIMAL(16,6)`; cantidades `DECIMAL(14,4)`; tasas `DECIMAL(7,4)`.
- `created_at` y `updated_at` en todas; `deleted_at` (eliminación lógica) en maestros: products, categories, customers, users, warehouses, cash_registers, price_lists, payment_methods.
- Las tablas fiscales e históricas (`electronic_documents`, `stock_movements`, `cash_movements`, `document_logs`, `*_logs`) **no se eliminan nunca**, ni de forma lógica: son *append-only* o con cambios de estado.
- Los enums se guardan como `VARCHAR` corto con validación en un Enum de PHP (más fácil de migrar que `ENUM` de MySQL).
- FKs: `ON DELETE RESTRICT` por defecto; `CASCADE` solo en tablas hijas puras (items de documentos borrador, pivotes).

## 1. Seguridad y usuarios

| Tabla | Finalidad | Campos clave | Índices / restricciones |
|---|---|---|---|
| `users` | Usuarios del sistema | id, name, email, password, email_verified_at, `default_company_id` FK null, `default_establishment_id` FK null, is_active, last_login_at, two_factor_* (starter kit), remember_token, timestamps, deleted_at | UNIQUE(email) |
| `company_user` | Pertenencia de un usuario a empresas | company_id FK, user_id FK, is_default bool, timestamps | PK(company_id, user_id); IDX(user_id) |
| `establishment_user` | Sucursales permitidas por usuario | company_id, establishment_id FK, user_id FK | PK(establishment_id, user_id) |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | Spatie Permission con `teams=true` → columna `company_id` (team_foreign_key) en roles y en los pivotes | — | Índices de Spatie + company_id |
| `activity_log` | Historial de actividad (spatie/activitylog) + `company_id` añadido | log_name, description, subject_type/id, causer_type/id, properties JSON (**sin secretos**), event, batch_uuid, company_id | IDX(company_id, created_at); IDX(subject_type, subject_id) |
| `sessions`, `password_reset_tokens`, `cache`, `jobs`, `job_batches`, `failed_jobs`, `notifications` | Estándar de Laravel | — | — |

## 2. Empresas y configuración

### `companies`
Finalidad: emisor y tenant. Campos: id, uuid, ruc CHAR(11), business_name, trade_name, fiscal_address, ubigeo CHAR(6), department, province, district, phones JSON, emails JSON, logo_path, thanks_message, `default_establishment_id` FK null, status (`activa`, `suspendida`), api_synced_at, api_snapshot_hash, timestamps.
Índices: UNIQUE(ruc), UNIQUE(uuid). Regla: `ruc` con dígito verificador válido; solo cambia por sincronización confirmada.

### `company_settings` (1:1)
company_id PK/FK, tax_regime (`general`, `rer`, `mype`, `rus`), nrus_category, igv_rate DECIMAL(7,4) (de `tasa_igv_vigente`), igv_rate_override null, icbper_factor DECIMAL(8,4), sunat_environment (`beta`, `production`), auto_send bool (default true), boleta_send_mode (`individual`, `resumen`), boleta_identification_threshold DECIMAL(14,2) (default 700), allow_negative_stock bool, default_pdf_format (`a4`, `a5`, `ticket-80`, `ticket-58`), default_currency CHAR(3), plan_snapshot JSON (de `/suscripcion/uso`, caché), timestamps.

### `api_integrations` (1:1)
company_id UNIQUE FK, base_url VARCHAR (validada contra lista permitida), api_key TEXT (cast `encrypted`), api_key_last4 CHAR(4), api_secret TEXT (cast `encrypted`, `$hidden`), credential_version INT, status VARCHAR, last_validated_at, last_error_code, last_error_message VARCHAR(500) (saneado), locked_until DATETIME null, webhook_token_hash CHAR(64) (sha256 del token del webhook), timestamps.
Regla: un solo registro por empresa. El secret nunca se selecciona en listados (`$hidden` + selección explícita de columnas en `IntegrationCredentialService`).

### `establishments`
id, company_id FK, api_id BIGINT null, cod_local CHAR(4), name, address, ubigeo CHAR(6), phone, email, is_main bool (`es_principal` en la API), is_default bool, is_active, synced_at, sync_hash, timestamps, deleted_at.
Índices: UNIQUE(company_id, cod_local), UNIQUE(company_id, api_id), IDX(company_id, is_active). Regla: una sola fila `is_default=1` por empresa (se garantiza en el Service dentro de una transacción).

### `document_series`
id, company_id FK, establishment_id FK, api_id null, document_type CHAR(2) (`01`, `03`, `07`, `08`, `09`, `31`), affects_type CHAR(2) null (NC/ND sobre 01 o 03), series CHAR(4), last_number INT UNSIGNED (réplica y reserva), numbering_mode (`api`, `local_reserved`), is_default bool, is_active bool, synced_at, timestamps.
Índices: UNIQUE(company_id, document_type, series), UNIQUE(company_id, api_id). Restricciones: el prefijo de la serie es coherente con el tipo (F/B/FC/BC/FD/BD/T/V), validado en el Request. `last_number` **nunca disminuye** (comprobado en el Service). Concurrencia: `SELECT … FOR UPDATE` al reservar.

### `certificates`
id, company_id FK, original_filename, uploaded_by FK users, uploaded_at, valid_from null, valid_until null (metadato informado o devuelto por la API), status (`vigente`, `reemplazado`, `vencido`), api_response_message, timestamps.
**No hay columna para el archivo ni para la contraseña**: el .pfx pasa en streaming a la API y se descarta.

### `api_sync_logs` / `api_sync_changes`
- `api_sync_logs`: id, company_id, scope (`empresa`, `sucursales`, `series`, `todo`), triggered_by FK users null (null = programado), status (`borrador`, `aplicado`, `descartado`, `fallido`), started_at, finished_at, summary JSON (contadores), error_message, timestamps.
- `api_sync_changes`: id, sync_log_id FK CASCADE, entity (`company`, `establishment`, `series`), entity_key, field, local_value TEXT, remote_value TEXT, action (`importar`, `actualizar_local`, `enviar_api`, `desactivar`, `ignorar`), status (`pendiente`, `aplicado`, `omitido`), timestamps.
Índices: IDX(company_id, created_at) y IDX(sync_log_id).

### `api_connection_logs`
id, company_id, kind (`validacion`, `prueba`, `health`, `sunat_estado`, `rotacion`, `recuperacion`), result (`ok`, `credenciales_invalidas`, `error_red`, `api_caida`, `sunat_no_disponible`), http_status, duration_ms, message, user_id null, created_at. IDX(company_id, created_at).

### `webhook_events`
id, company_id, received_at, signature_valid bool null, event_type, external_id, payload JSON (sin secretos), processed_at, result. UNIQUE(company_id, event_type, external_id) si el payload trae un id (idempotencia de webhooks).

### `ubigeos`
code CHAR(6) PK, department, province, district, department_code CHAR(2), province_code CHAR(4). Global (sin company_id); se siembra y se puede resincronizar desde `/catalogos/ubigeo/*`.

## 3. Productos e inventario

| Tabla | Campos clave | Índices / reglas |
|---|---|---|
| `categories` | id, company_id, parent_id FK self null, name, is_active, timestamps, deleted_at | UNIQUE(company_id, parent_id, name) |
| `units` | id, company_id null (null = catálogo SUNAT global), sunat_code VARCHAR(3) (cat. 03), name, symbol, is_active | UNIQUE(company_id, sunat_code) |
| `products` | id, company_id, category_id FK null, unit_id FK, type (`bien`, `servicio`), code, name, description, sunat_product_code VARCHAR(8) null (cat. 25), igv_affectation CHAR(2) (cat. 07, default `10`), icbper_applies bool, purchase_price DECIMAL(16,6), sale_price DECIMAL(16,6) (**con IGV**), min_price null, tracks_stock bool, is_active, timestamps, deleted_at | UNIQUE(company_id, code); IDX(company_id, name); FULLTEXT(name, description) |
| `product_barcodes` | id, company_id, product_id FK CASCADE, barcode | UNIQUE(company_id, barcode) |
| `product_images` | id, company_id, product_id FK CASCADE, path, is_primary, sort | — |
| `price_lists` | id, company_id, name, is_default, is_active | UNIQUE(company_id, name) |
| `product_prices` | id, company_id, product_id, price_list_id, price DECIMAL(16,6), min_quantity DECIMAL(14,4) default 1 | UNIQUE(product_id, price_list_id, min_quantity) |
| `warehouses` | id, company_id, establishment_id FK, name, is_default, is_active, deleted_at | UNIQUE(company_id, name) |
| `product_stocks` | id, company_id, product_id, warehouse_id, quantity DECIMAL(14,4), reserved DECIMAL(14,4), min_stock DECIMAL(14,4), avg_cost DECIMAL(16,6), updated_at | UNIQUE(warehouse_id, product_id); bloqueo `FOR UPDATE` en cada movimiento |
| `stock_movements` (kardex) | id, company_id, product_id, warehouse_id, type, quantity DECIMAL(14,4) (con signo), unit_cost, total_cost, balance_quantity, balance_avg_cost, source_type/source_id (morph: sale, sale_return, inventory_adjustment, stock_transfer, purchase_entry), notes, user_id, occurred_at, created_at | IDX(company_id, product_id, warehouse_id, id); **inmutable** (sin update ni delete; la corrección se hace con un movimiento inverso) |
| `inventory_adjustments` + `inventory_adjustment_items` | adjustment: id, company_id, warehouse_id, reason (`merma`, `conteo`, `danio`, `inventario_inicial`, `otro`), status (`borrador`, `aprobado`, `anulado`), approved_by, approved_at, notes · items: product_id, system_qty, counted_qty, difference, unit_cost | — |
| `stock_transfers` + `stock_transfer_items` | transfer: id, company_id, from_warehouse_id, to_warehouse_id, status (`borrador`, `enviada`, `recibida`, `anulada`), dispatch_guide_id null, sent_at, received_at, user_ids · items: product_id, quantity | CHECK(from ≠ to) |

## 4. Clientes

| Tabla | Campos clave | Índices / reglas |
|---|---|---|
| `customers` | id, company_id, document_type CHAR(1) (cat. 06), document_number VARCHAR(15), name (razón social o nombre completo), first_names null, last_names null, trade_name null, email, phone, price_list_id null, credit_limit DECIMAL(14,2) null, credit_days INT null, is_active, source (`manual`, `consulta_api`), verified_at null, timestamps, deleted_at | UNIQUE(company_id, document_type, document_number); IDX(company_id, name) |
| `customer_addresses` | id, company_id, customer_id FK CASCADE, address, ubigeo null, is_fiscal bool, is_default bool | — |
| `customer_lookups` | id, company_id, document_type, document_number, result (`encontrado`, `no_encontrado`, `error`), response_snapshot JSON (solo los campos usados), user_id, created_at | IDX(company_id, document_number) |

Cliente «consumidor final»: un registro sembrado por empresa (`document_type 0`, `document_number 99999999`, según #87).

## 5. Ventas y caja

| Tabla | Campos clave | Índices / reglas |
|---|---|---|
| `payment_methods` | id, company_id, name, kind (`efectivo`, `tarjeta`, `billetera`, `transferencia`, `credito`), affects_cash bool, requires_reference bool, is_active | UNIQUE(company_id, name) |
| `sales` | id, uuid, company_id, establishment_id, warehouse_id, cash_session_id null, customer_id, user_id, sale_number (correlativo interno por empresa, p. ej. V-000123), document_kind (`factura`, `boleta`, `nota_venta`), currency CHAR(3), exchange_rate DECIMAL(10,4) null, payment_condition (`contado`, `credito`), price_list_id null, subtotales: op_gravadas, op_exoneradas, op_inafectas, op_exportacion, op_gratuitas, global_discount, igv, icbper, total, rounding; paid_amount, balance; status (`borrador`, `completada`, `anulada`, `devuelta_parcial`, `devuelta_total`), payment_status, issued_at, voided_at, void_reason, notes, `idempotency_key` UUID (doble clic en el POS), timestamps | UNIQUE(company_id, sale_number); UNIQUE(company_id, idempotency_key); IDX(company_id, issued_at); IDX(company_id, customer_id) |
| `sale_items` | id, company_id, sale_id FK CASCADE (solo en borrador), product_id, **copia**: code, description, unit_code, sunat_product_code, igv_affectation; quantity, unit_price (con IGV), unit_value (sin IGV), discount_amount, base_amount, igv_amount, icbper_amount, total, line_number | IDX(sale_id) |
| `sale_installments` | id, company_id, sale_id, number, due_date, amount, paid_amount, status | UNIQUE(sale_id, number) |
| `payments` | id, company_id, sale_id, payment_method_id, cash_session_id null, amount, received_amount null, change_amount null, reference, paid_at, user_id, status (`confirmado`, `anulado`), api_payment_id null | IDX(company_id, paid_at) |
| `quotations` + `quotation_items` | Cotizaciones locales (convertibles en venta) | — |
| `cash_registers` | id, company_id, establishment_id, name, is_active, deleted_at | UNIQUE(company_id, name) |
| `cash_sessions` | id, company_id, cash_register_id, opened_by, opened_at, opening_amount, closed_by null, closed_at null, expected_cash, counted_cash, difference, difference_reason, status (`abierta`, `cerrada`) | Una sola sesión abierta por caja: columna generada `open_marker = IF(status='abierta', cash_register_id, NULL)` + UNIQUE(open_marker); ídem por usuario |
| `cash_movements` | id, company_id, cash_session_id, type (`ingreso_venta`, `egreso_devolucion`, `ingreso_manual`, `egreso_manual`, `retiro`), payment_method_id, amount, concept, source_type/id, user_id, created_at | Inmutable; IDX(cash_session_id) |
| `cash_counts` | id, company_id, cash_session_id, denomination DECIMAL(8,2), quantity, subtotal | — |

## 6. Facturación electrónica

### `electronic_documents`
| Campo | Tipo | Nota |
|---|---|---|
| id, uuid | — | — |
| company_id, establishment_id, document_series_id | FK | — |
| source_type / source_id | morph | sale, sale_return, (manual) |
| document_type | CHAR(2) | 01, 03, 07, 08, 09, 31 |
| series | CHAR(4) | — |
| number | INT UNSIGNED null | null hasta que la API lo asigne (modo A) o reservado (modo B) |
| issue_date, due_date | DATE | — |
| currency | CHAR(3) | — |
| customer_doc_type, customer_doc_number, customer_name, customer_address | copia | El cliente se congela en el documento |
| related_document_id | FK self null | NC/ND → documento afectado |
| reason_code, reason_description | null | Motivos cat. 09/10 |
| op_gravadas, op_exoneradas, op_inafectas, op_exportacion, op_gratuitas, igv, icbper, total | DECIMAL(14,2) | Totales calculados en local |
| api_totals | JSON null | Totales devueltos por la API |
| totals_mismatch | bool | — |
| api_id | BIGINT null | ID en la API |
| idempotency_key | CHAR(36) | Generado antes del primer intento |
| payload_hash | CHAR(64) | sha256 del payload enviado (detecta cambios entre intentos) |
| revision | INT | +1 en cada corrección (PUT) |
| send_mode | `automatico`, `manual`, `resumen` | — |
| status | estado interno (06 §5) | — |
| sunat_status | `pendiente`, `enviado`, `aceptado`, `rechazado` | — |
| sunat_code, sunat_description, sunat_notes JSON | — | Respuesta CDR (nombres exactos tras la Fase 1) |
| ticket | VARCHAR null | Guías / RC / RA |
| attempts, last_attempt_at, next_check_at | — | Seguimiento |
| voided_status | `no`, `en_proceso`, `anulado` | — |
| accepted_at, timestamps | — | — |

Índices: UNIQUE(company_id, document_type, series, number) (los `number` null no colisionan en MySQL); UNIQUE(company_id, idempotency_key); UNIQUE(company_id, document_type, api_id); IDX(company_id, sunat_status, next_check_at); IDX(company_id, issue_date).

### Tablas hijas y relacionadas

| Tabla | Campos clave |
|---|---|
| `electronic_document_items` | id, company_id, electronic_document_id FK, line_number, code, description, unit_code, sunat_product_code, quantity, unit_price, unit_value, igv_affectation, discount, base, igv, icbper, total, `free_unit_value` null |
| `electronic_document_installments` | id, electronic_document_id, number, amount, due_date |
| `document_responses` | id, company_id, electronic_document_id, source (`api_create`, `api_status`, `consultar_cpe`, `consultar_cdr`, `webhook`), http_status, estado, mensaje, sunat_status, sunat_code, body JSON (saneado), created_at |
| `document_logs` | id, company_id, electronic_document_id, event (`creado`, `intento_envio`, `respuesta`, `timeout`, `reconciliado`, `corregido`, `reintento`, `descarga`, `anulacion`), level, message, context JSON, user_id null, created_at (inmutable) |
| `document_files` | id, uuid, company_id, electronic_document_id (o documentable morph para RC/RA), kind (`xml`, `cdr`, `pdf_a4`, `pdf_a5`, `pdf_ticket80`, `pdf_ticket58`), disk, path, size, sha256, downloaded_at · UNIQUE(electronic_document_id, kind) |
| `daily_summaries` + `daily_summary_items` | summary: id, company_id, api_id, summary_date, kind (`envio`, `anulacion`), status, sunat_status, ticket, sunat_code, sunat_description · items: electronic_document_id, item_status (1 adicionar / 3 anular), result |
| `voided_communications` + `voided_communication_items` | communication: id, company_id, api_id, kind (`RA`, `RR`), generation_date, communication_date, status, sunat_status, ticket · items: electronic_document_id, reason |
| `dispatch_guides` + `dispatch_guide_items` | guide: id, company_id, electronic_document_id (tipo 09/31), transfer_reason (cat. 20), transport_mode (01/02), transfer_date, delivery_to_carrier_date, total_weight, weight_unit, packages, start_ubigeo/address/ruc/cod_local, end_*, carrier JSON, vehicles JSON, drivers JSON, indicators JSON, related_docs JSON, source (venta / transferencia) · items: product_id null, code, description, quantity, unit |

### Reportes

`report_exports`: id, company_id, user_id, report, filters JSON, format, status, path, rows, expires_at.

## 7. Diagrama entidad-relación (núcleo)

```mermaid
erDiagram
  companies ||--|| company_settings : ""
  companies ||--|| api_integrations : ""
  companies ||--o{ establishments : ""
  companies ||--o{ company_user : ""
  users ||--o{ company_user : ""
  establishments ||--o{ document_series : ""
  establishments ||--o{ warehouses : ""
  establishments ||--o{ cash_registers : ""
  companies ||--o{ api_sync_logs : ""
  api_sync_logs ||--o{ api_sync_changes : ""
  companies ||--o{ certificates : ""
  categories ||--o{ products : ""
  units ||--o{ products : ""
  products ||--o{ product_prices : ""
  price_lists ||--o{ product_prices : ""
  products ||--o{ product_stocks : ""
  warehouses ||--o{ product_stocks : ""
  products ||--o{ stock_movements : ""
  warehouses ||--o{ stock_movements : ""
  customers ||--o{ customer_addresses : ""
  customers ||--o{ sales : ""
  users ||--o{ sales : "vendedor"
  cash_registers ||--o{ cash_sessions : ""
  cash_sessions ||--o{ cash_movements : ""
  cash_sessions ||--o{ sales : ""
  sales ||--o{ sale_items : ""
  sales ||--o{ payments : ""
  payment_methods ||--o{ payments : ""
  sales ||--o{ sale_installments : ""
  sales ||--o{ electronic_documents : "origen"
  document_series ||--o{ electronic_documents : ""
  electronic_documents ||--o{ electronic_document_items : ""
  electronic_documents ||--o{ document_responses : ""
  electronic_documents ||--o{ document_logs : ""
  electronic_documents ||--o{ document_files : ""
  electronic_documents ||--o| electronic_documents : "afecta (NC/ND)"
  daily_summaries ||--o{ daily_summary_items : ""
  electronic_documents ||--o{ daily_summary_items : ""
  voided_communications ||--o{ voided_communication_items : ""
  electronic_documents ||--o{ voided_communication_items : ""
  electronic_documents ||--o| dispatch_guides : "tipo 09/31"
  dispatch_guides ||--o{ dispatch_guide_items : ""
```

## 8. Transacciones, concurrencia e integridad

| Operación | Transacción | Bloqueos |
|---|---|---|
| Confirmar venta | Una sola: venta + ítems + pagos + movimientos de caja + movimientos de stock + `electronic_documents` (`por_emitir`) | `product_stocks FOR UPDATE` (en orden de product_id para evitar deadlocks); `cash_sessions FOR SHARE`; `document_series FOR UPDATE` (solo en modo B) |
| Emitir (job) | Fuera de la transacción de la venta; el lock lógico es `ShouldBeUnique(document_id)` + `status` en compare-and-set (`UPDATE … SET status='enviando' WHERE id=? AND status IN (...)`) | — |
| Anular / devolver | Transacción local al **aceptarse** la anulación o la NC | `product_stocks FOR UPDATE` |
| Aplicar sincronización | Transacción única | `document_series FOR UPDATE` |
| Cierre de caja | Transacción; ninguna venta nueva en la sesión mientras `status=cerrando` | `cash_sessions FOR UPDATE` |
| Doble clic en el POS | `sales.idempotency_key` UNIQUE | — |

Auditoría: activity_log (quién y qué), document_logs (vida fiscal), api_sync_logs (configuración), api_connection_logs (integración), stock_movements y cash_movements (inmutables).
