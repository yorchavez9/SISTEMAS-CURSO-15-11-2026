# 08 · Flujos de negocio

Corresponde a la sección 10 y al entregable 12. Los endpoints son rutas reales de la colección (con su `#N`). Abreviaturas: **T** = tablas, **E** = endpoints, **S** = servicios Laravel, **P** = pantallas React, **UI** = componentes shadcn/ui, **V** = validaciones, **R** = respuesta esperada, **X** = errores posibles.

---

### F1. Registro de empresa
1. **Caso A (lo habitual):** la empresa ya existe en la API → pasa directo a F2.
2. **Caso B:** asistente «Crear cuenta en la API»: datos (RUC, razón social, dirección, ubigeo, departamento, provincia, distrito, régimen, plan, entorno), usuario y clave SOL, client_id/secret GRE y certificado .pfx + contraseña.
3. Laravel envía `POST /registro` (#1, multipart) en streaming. El .pfx y las claves no se guardan.
4. La API devuelve `api_key` + `api_secret` **una sola vez** → se guardan cifrados al instante (F2, paso 5) y se pide al usuario que los respalde.
- **T:** companies, company_settings, api_integrations, certificates (metadatos), api_connection_logs · **E:** `GET /planes` (#2), `POST /registro` (#1) · **S:** CompanyConfigurationService, IntegrationCredentialService · **P:** `settings/integration` (asistente) · **UI:** Dialog multipaso, Input, Select, Input file, Progress, Alert · **V:** RUC módulo 11, ubigeo existente, .pfx ≤ 1 MB · **R:** credenciales y empresa creada · **X:** RUC ya registrado, certificado inválido o contraseña incorrecta (422), API caída.

### F2. Configuración de API KEY y API SECRET
1. El administrador abre Configuración › Integración API.
2. Ingresa la key, el secret y el entorno/URL (Select de hosts permitidos).
3. `StoreIntegrationRequest` valida el formato (no vacío y longitud) y la autorización `settings.integration.manage`.
4. `IntegrationCredentialService::validateAndStore()` llama a F3 **antes** de persistir.
5. Si es válido: guarda (`encrypted`), `api_key_last4`, `credential_version+1`, `status=conectada`.
6. Redirige con un toast «Conexión establecida» y habilita la sincronización.
- **T:** api_integrations, api_connection_logs, activity_log · **E:** `GET /empresa` (#3) · **P:** settings/integration · **UI:** Card, Input (password), Button, Alert, Sonner · **V:** el secret nunca vuelve en las props; al editar, un campo vacío = «mantener el actual» · **X:** 401 «Credenciales de API inválidas.» (verificado) → error del formulario sin guardar.

### F3. Validación de conexión
1. `GET /api/health` (#347): ¿la API responde? Revisa `checks[]`.
2. `GET /v1/empresa` (#3) con las credenciales: 200 → válidas; 401 → inválidas.
3. `GET /v1/sunat/estado` (#199): disponibilidad de SUNAT (`circuit`).
4. Se registra en `api_connection_logs` y se actualiza `api_integrations.status`.
- **S:** ConnectionStatusService · **P:** settings/status · **UI:** Badge (conectada, credenciales inválidas, API caída, SUNAT no disponible), Card, Skeleton · **X:** timeout → `error_conexion` (no es un problema de credenciales).

### F4. Consulta de datos de empresa
1. `GET /empresa` (#3/#38) → se mapea a CompanySnapshot (ruc, razón social, nombre comercial, dirección, ubigeo, régimen, `tasa_igv_vigente`, plan, certificado).
2. Se muestran lado a lado con los datos locales.
- **T:** api_sync_logs, api_sync_changes · **S:** ConfigurationSyncService · **P:** settings/company, settings/sync · **UI:** Table de diferencias, Badge · **X:** campos desconocidos → se ignoran y se registran (por G-1).

### F5. Sincronización de datos
1. Se calculan las diferencias campo a campo (05 §9).
2. El usuario marca qué aplicar y en qué sentido (API → local, o local → API con `PUT /empresa` (#5)).
3. Se aplica en una transacción; el log queda `aplicado`.
4. Si cambió el régimen o la tasa de IGV: AlertDialog que avisa del impacto en los precios y en el cálculo, y nota en el log.
- **E:** `GET /empresa`, `PUT /empresa` (#5, #33–#37), `POST /empresa/logo` (#6) · **UI:** Checkbox, Accordion, AlertDialog · **V:** no se aplica nada sin confirmación; RUC distinto del RUC local → bloqueo (es otra empresa).

### F6. Consulta y sincronización de sucursales
1. `GET /sucursales` (#15) → se empareja por `api_id` y, si falta, por `cod_local`.
2. Diferencias: nuevas en la API (importar), modificadas, solo locales (crear en la API con `POST /sucursales` #13/#14, o mantener solo en local) y desaparecidas en la API (desactivar).
3. Crear y editar desde el sistema: `POST /sucursales`, `PUT /sucursales/{id}` (#17); eliminar: `DELETE` (#18) solo si no tiene comprobantes (la API lo valida) y no tiene datos locales asociados.
- **T:** establishments, warehouses (se crea un almacén predeterminado al importar), cash_registers · **S:** EstablishmentService · **UI:** Data Table, Dialog, Combobox ubigeo (`/catalogos/ubigeo/*` #312–#314) · **V:** cod_local de 4 dígitos y único; "0000" = principal · **X:** cod_local duplicado (422).

### F7. Consulta y sincronización de series
1. `GET /series` (#20) → se empareja por `api_id` o por `(tipo, serie)`.
2. Se importan las nuevas; se actualizan sucursal, estado y **correlativo hacia arriba**.
3. Crear: `POST /series` (#19, en lote) o `POST /series/init-defaults` (#23). Activar o desactivar: `PUT /series/{id}` (#22). Eliminar: `DELETE /series/{id}` (#24) solo si no se usó nunca.
4. Se verifica que exista al menos una serie activa de factura o boleta por sucursal operativa.
- **T:** document_series · **S:** DocumentSeriesService · **UI:** Data Table agrupada, Dialog con filas, Switch · **V:** prefijo según el tipo; `last_number` no disminuye · **X:** serie duplicada.

### F8. Establecimiento predeterminado
1. Se marca en el Data Table de sucursales (acción «Predeterminada»).
2. Transacción: se quita la marca anterior y se pone la nueva (`companies.default_establishment_id`).
3. Por usuario: `users.default_establishment_id` (opcional). En el POS manda la sucursal de la caja abierta.
- **UI:** DropdownMenu, Badge «Predeterminada» · **V:** debe estar activa y tener al menos una serie activa.

### F9. Serie predeterminada
1. Por sucursal y tipo de comprobante: `document_series.is_default`.
2. `BillingContext::series(tipo)` la usa automáticamente.
- **V:** activa y del tipo correcto; NC/ND con `affects_type`.

### F10. Registro de clientes
1. Alta desde Clientes o en el POS (Dialog rápido).
2. Se elige el tipo de documento y se escribe el número → «Consultar» → `GET /buscar-documento?tipo=&numero=` (#32).
3. Dialog de revisión con los datos encontrados → confirmar → `CustomerService::create()`.
- **T:** customers, customer_addresses, customer_lookups · **UI:** Dialog, Input, Select, Alert · **V:** formato, dígito verificador del RUC, único por empresa · **X:** no encontrado → alta manual permitida (marcada `source=manual`).

### F11. Registro de productos
1. Formulario: datos, categoría, unidad (cat. 03), afectación del IGV, precios (con IGV), listas de precios, código SUNAT (Combobox con `GET /catalogos/producto-sunat?q=` #315, validado con #317), imágenes, stock mínimo e inventario inicial por almacén.
2. Transacción: producto + precios + stock inicial (movimiento `inventario_inicial`).
- **T:** products, product_prices, product_barcodes, product_images, product_stocks, stock_movements · **S:** ProductService, InventoryService · **UI:** Form, Combobox, Input file, Tabs · **V:** código y barras únicos; precio ≥ 0; la afectación 10 requiere régimen distinto de `rus`.

### F12. Apertura de caja
1. El cajero elige la caja (de su sucursal) y el monto inicial (o arqueo por denominación).
2. Se valida que no haya otra sesión abierta en esa caja ni del mismo usuario.
- **T:** cash_sessions, cash_counts · **S:** CashRegisterService · **P:** cash/index · **UI:** Dialog, Input, Card · **X:** caja ya abierta (409 de dominio).

### F13. Registro de una venta
1. POS (con caja abierta) → tipo de comprobante → cliente → productos → descuentos → cobro.
2. `ConfirmSaleRequest` → `ConfirmSaleAction` en una transacción (07 §8): recálculo en el servidor (`SaleCalculator`), stock, pagos, caja y `electronic_documents(status=por_emitir, idempotency_key)`.
3. Evento `SaleConfirmed` → `IssueElectronicDocumentJob` (afterCommit).
4. Respuesta inmediata: pantalla de éxito con el estado «Emitiendo…» y polling.
- **V:** factura ⇒ cliente con RUC; boleta ≥ umbral ⇒ cliente identificado; `rus` ⇒ solo boleta; stock (según la política); suma de pagos = total (contado) o cuotas = total (crédito); descuento ≤ permitido · **X:** stock insuficiente, sin caja, empresa no lista para facturar (la venta se puede guardar como «nota de venta» si así se configura).

### F14. Emisión de factura
1. El job adquiere el lock (compare-and-set `por_emitir → enviando`).
2. `InvoicePayloadBuilder` arma: serie (BillingContext), correlativo (solo en modo B), fecha_emision (fecha de la venta, `America/Lima`), tipo_operacion `0101` (o `0200` en exportación), tipo_moneda, forma_pago (`Contado`, `Credito`), `cliente{tipo_doc, num_doc, razon_social, direccion}`, `items[{codigo, cod_producto_sunat, descripcion, unidad, cantidad, precio_unitario, tip_afe_igv, descuentos[], mto_valor_unitario, factor_icbper}]`, `cuotas[]`, `descuentos_globales[]` y `enviar_automatico` según la configuración.
3. `POST /facturas` (#46–#65) con `Idempotency-Key` (modo A, si se confirma).
4. 2xx → guarda `api_id`, número, totales de la API, `sunat_status` → `registrado_api` / `pendiente_sunat` → programa `PollDocumentStatusJob`.
5. 422 → `error_validacion` con `errores` → bandeja de rechazados («error antes de SUNAT»).
6. Timeout o 5xx → `incierto` → `ReconcileDocumentsJob` (11 §3).
- **T:** electronic_documents, electronic_document_items, document_responses, document_logs · **S:** ElectronicDocumentService, SunatDispatchService · **X:** cupo agotado → `bloqueado_cupo` con aviso al administrador.

### F15. Emisión de boleta
Igual que F14 con `POST /boletas` (#85–#92) y estas diferencias: cliente `tipo_doc 1` o `0` (consumidor final según #87); con `boleta_send_mode=resumen` se envía `solo_registro:true` (#90) y el documento queda `pendiente` hasta el RC (F16b); en régimen `rus` la API fija `0113` (#88).

### F16. Envío a SUNAT
- **Automático:** lo hace la API al crear (por defecto).
- **Manual:** `enviar_automatico:false` → botón «Enviar» → `POST /{tipo}/{id}/enviar` (#66, #102, #113, #127, #162) → la API encola y pasa a `enviado`.
- **F16b. Resumen diario:** job programado a las 23:00 (y botón manual) → `POST /resumenes {fecha_resumen}` (#135) → la API toma todas las boletas pendientes de esa fecha → `daily_summaries` + `PollTicketStatusJob` con `GET /resumenes/{id}/estado` (#141), que trae el estado por boleta. Plazo ≤ 7 días; alerta desde el día 5.
- **UI:** Button, Badge, Tooltip (plazo) · **X:** documento ya aceptado (la API rechaza `/enviar`).

### F17. Recepción de la respuesta
1. Polling con backoff `GET /{tipo}/{id}` (#74, #95, #117, #130, #178); guías `GET /guias-remision/{id}/estado` (#169); RC/RA `/estado` (#141, #152).
2. Webhook (si está configurado): `POST /webhooks/sunat-api/{company_uuid}` con token → se registra en `webhook_events` → `ProcessSunatWebhookJob` **vuelve a consultar** con GET (fuente confiable).
3. Estado final → evento `ElectronicDocumentAccepted` o `ElectronicDocumentRejected`.
- **T:** document_responses, electronic_documents · **X:** se agotan los intentos de polling → `requiere_revision` y la verificación pasa a `GET /consultar-cpe` (#200).

### F18. Almacenamiento de PDF, XML y CDR
1. Al aceptarse: `DownloadDocumentFilesJob` → `GET /{tipo}/{id}/xml` (#76), `/cdr` (#77) y `/pdf?format=<predeterminado>` (#78–#81).
2. Se guardan en el disco privado `companies/{uuid}/cpe/{tipo}/{serie}-{numero}.{ext}` con sha256.
3. Si el CDR falta: `POST /consultar-cdr` (#204).
4. Otros formatos de PDF se descargan bajo demanda y se guardan en caché.
- **T:** document_files · **UI:** botones de descarga, Tooltip · **V:** content-type correcto; tamaño > 0.

### F19. Consulta de estado
- En el detalle del comprobante: estado local + «Actualizar estado» (GET) + «Verificar en SUNAT» (`GET /consultar-cpe` #200–#203 con ruc, tipo, serie, correlativo, fecha y total).
- Línea de tiempo con `document_logs`.

### F20. Gestión de rechazos
1. Bandeja «Rechazados / con error» (`sunat_status=rechazado` o `status=error_validacion`).
2. Se muestran el código y el mensaje de SUNAT o la API.
3. Corregible (datos del cliente, ítems): formulario de corrección → `PUT /{tipo}/{id}` (#75, #193–#198), que **reenvía automáticamente**. `revision+1`; en guías se envía el payload completo.
4. No corregible (o se decide no corregir): se anula la venta en local (stock y caja) y el documento queda rechazado. Un rechazado **no existe** para SUNAT, así que no necesita baja.
5. Boleta no aceptada: opción `DELETE /boletas/{id}` (#97).
- **Regla:** corregir los ítems de un comprobante **cambia la venta** → se exige el permiso `billing.correct` y se registra la diferencia entre la venta y el comprobante (ajuste de venta).

### F21. Emisión de notas de crédito
1. Desde el detalle de un comprobante aceptado → asistente: motivo cat. 09 (01 anulación, 02 error de RUC, 03 error de descripción, 04 descuento global, 05 descuento por ítem, 06 devolución total, 07 devolución por ítem, 08 bonificación, 09 disminución de valor, 10 otros, 13 ajuste de cuotas o fechas de pago).
2. Prellenado: `doc_afectado_tipo/serie/correlativo`, cliente, moneda e ítems (editables según el motivo).
3. Serie FC__ (sobre factura) o BC__ (sobre boleta) → `POST /notas-credito` (#107–#112).
4. Al aceptarse: si el motivo es 01, 06 o 07 → `sale_returns` + reingreso de stock + egreso de caja o saldo a favor (según la elección del usuario).
- **V:** suma de las NC ≤ total del documento; misma moneda; cantidades ≤ disponibles.

### F22. Emisión de notas de débito
Desde un comprobante aceptado → motivo cat. 10 (01 intereses por mora, 02 aumento de valor, 03 penalidades) → `POST /notas-debito` (#122–#126) con serie FD__/BD__ → aumenta la cuenta por cobrar (nuevo `sale_installment` o cargo).

### F23. Anulación de comprobantes
`VoidingService::plan(document)` elige la vía:

| Documento | Estado | Plazo | Vía | Endpoint |
|---|---|---|---|---|
| Factura, NC, ND | aceptado | ≤ 7 días | Comunicación de baja (RA) | `POST /anulaciones` (#145–#148) |
| Boleta (y sus notas) | aceptada | ≤ 7 días | Resumen diario con `anular[]` | `POST /resumenes` (#136) |
| Cualquiera | aceptado | > 7 días | NC motivo 01 (anulación de la operación) | `POST /notas-credito` |
| Cualquiera | rechazado o no enviado | — | Anulación local (no existe en SUNAT); boleta: `DELETE` | (#97) |

Seguimiento: `GET /anulaciones/{id}/estado` (#152) y `/cdr` (#154). Al aceptarse: venta `anulada`, stock reingresado y caja ajustada.
- **UI:** asistente en Dialog con explicación de la vía elegida + AlertDialog de confirmación · **Permiso:** `billing.void`.

### F24. Cierre de caja
1. El cajero pulsa «Cerrar caja» → la sesión pasa a `cerrando` (bloquea ventas nuevas).
2. Resumen: inicial, ventas por método, ingresos y egresos manuales, efectivo esperado.
3. Arqueo por denominación → contado → diferencia → justificación si ≠ 0.
4. Confirmar → `cerrada`, PDF del cierre y aviso al supervisor si la diferencia supera el umbral.
- **T:** cash_sessions, cash_movements, cash_counts · **UI:** Sheet o página, Table, Input numérico, Alert, AlertDialog · **V:** sin ventas en estado `borrador` en la sesión.
