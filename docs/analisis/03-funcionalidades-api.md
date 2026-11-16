# 03 · Mapa de funcionalidades de la API, disponibles y faltantes

Este documento responde a las secciones 3.1 (inconsistencias), 4 y a los entregables 4 y 5 del encargo. Toda afirmación sobre la API se apoya en la colección; cuando algo **no** está en ella se indica de forma explícita.

## 1. Visión general de la API

La colección describe a **API SUNAT PRO**, un servicio multiempresa (*tenant* = empresa) que:

- guarda el certificado digital, la clave SOL y las credenciales GRE de la empresa (`POST /registro`, `POST /empresa/certificado`);
- **genera el XML UBL 2.1, lo firma, lo envía a SUNAT y guarda el CDR** (`/xml`, `/cdr`, `/enviar`);
- **genera las representaciones impresas en PDF** (A4, A5, ticket 80 mm, ticket 58 mm);
- **administra sucursales, series y correlativos** (`/sucursales`, `/series`);
- maneja la cola de envíos, el circuito de protección ante caídas de SUNAT (`/sunat/estado`) y el reenvío;
- incluye extras: panel, reportes, SIRE, cotizaciones, notas de venta, pagos/cobranzas, retenciones, percepciones y liquidaciones de compra.

**Consecuencia para el diseño:** el sistema de ventas **no firma XML, no habla con SUNAT y no custodia el certificado**. Su responsabilidad fiscal es: armar un payload correcto y coherente con la venta, enviarlo a la API sin duplicarlo, seguir el estado hasta el resultado final y guardar los archivos devueltos.

## 2. Mapa de funcionalidades (comprobadas en la colección)

| # | Funcionalidad | ¿Existe en la API? | Endpoints | Parámetros clave | Devuelve | Tablas del sistema | Pantallas | Relación con otros módulos |
|---|---|---|---|---|---|---|---|---|
| F1 | Facturas (01) | ✅ | `POST/GET /facturas`, `GET/PUT /facturas/{id}`, `/enviar`, `/reenviar`, `/xml`, `/cdr`, `/pdf`, `/pagos`, `/masivo` | serie, correlativo (opc.), fecha_emision, tipo_operacion, tipo_moneda, forma_pago, cliente{}, items[], cuotas[], detraccion{}, percepcion{}, anticipos[], descuentos_globales[], guias[], enviar_automatico | Documento con id interno de la API y estado | electronic_documents, electronic_document_items, electronic_document_installments, document_logs, document_files | Venta (POS) › Emitir; Comprobantes | Nace de una venta; afecta caja (pagos) e inventario (vía venta) |
| F2 | Boletas (03) | ✅ | `POST/GET /boletas`, `GET/PUT/DELETE /boletas/{id}`, `/enviar`, `/reenviar`, `/xml`, `/cdr`, `/pdf`, `/pagos` | igual que factura + `solo_registro` | Ídem | Ídem | Ídem | Puede depender de Resumen diario |
| F3 | Notas de crédito (07) | ✅ | `POST/GET /notas-credito`, `GET/PUT /{id}`, `/enviar`, `/reenviar`, `/xml`, `/cdr`, `/pdf` | doc_afectado_tipo/serie/correlativo, cod_motivo (cat. 09), des_motivo, items[] | Ídem | electronic_documents (related_document_id), sale_returns | Comprobantes › Emitir NC | Devoluciones: reingreso de stock y egreso de caja |
| F4 | Notas de débito (08) | ✅ | `POST/GET /notas-debito`, `GET/PUT /{id}`, `/enviar`, `/reenviar`, `/xml`, `/cdr`, `/pdf` | doc_afectado_*, cod_motivo (cat. 10), items[] | Ídem | electronic_documents | Comprobantes › Emitir ND | Cuentas por cobrar |
| F5 | Guía de remisión remitente (09) | ✅ | `POST/GET /guias-remision`, `GET/PUT /{id}`, `/enviar`, `/estado`, `/xml`, `/cdr`, `/pdf` | cod_traslado (cat. 20), mod_traslado, partida/llegada (ubigeo, dirección, ruc, cod_local), transportista{}, vehiculo{}, conductor(es), items[], peso_total, indicadores[] | Ídem + consulta por ticket (REST GRE) | dispatch_guides, dispatch_guide_items | Guías de remisión | Transferencias entre almacenes; ventas con despacho |
| F6 | Guía de remisión transportista (31) | ✅ (solo producción, no beta) | `POST /guias-remision-transportista` o `POST /guias-remision` con `tipo_documento:"31"` | remitente{}, doc_relacionado{}, datos_subcontratador{}, datos_pagador_flete{} | Ídem | dispatch_guides | Guías (opcional) | Solo empresas de transporte |
| F7 | Emisión de comprobantes | ✅ | POST de cada tipo | — | — | — | — | — |
| F8 | Envío a SUNAT | ✅ automático por defecto + manual | `POST /{tipo}/{id}/enviar` (pasa a `enviado` y encola un job) | `enviar_automatico:false` al crear | Estado `enviado`, luego `aceptado` o `rechazado` | electronic_documents.sunat_status, document_logs | Comprobantes › Enviar | Cola de jobs del sistema |
| F9 | Generación de XML / firma digital | ✅ **interna de la API** (no hay endpoint “generar” ni “firmar”: ocurre al crear) | Descarga: `GET /{tipo}/{id}/xml` | — | XML UBL 2.1 firmado | document_files | Detalle de comprobante | — |
| F10 | PDF | ✅ | `GET /{tipo}/{id}/pdf?format=a4\|a5\|ticket-80\|ticket-58` | format (ver inconsistencia `formato`) | PDF | document_files | Detalle / impresión POS | Impresión del ticket de venta |
| F11 | Descarga de CDR | ✅ | `GET /{tipo}/{id}/cdr`, `POST /consultar-cdr` | ruc_emisor, tipo_doc, serie, correlativo | ZIP del CDR | document_files, document_responses | Detalle | — |
| F12 | Consulta de estado | ✅ | `GET /{tipo}/{id}` (estado en la API), `GET /guias-remision/{id}/estado`, `GET /resumenes/{id}/estado`, `GET /anulaciones/{id}/estado`, `GET /consultar-cpe` (validez en SUNAT) | — | Estado | electronic_documents, document_responses | Detalle / monitor | Job de sincronización |
| F13 | Consulta de documentos emitidos | ✅ | `GET /{tipo}` con filtros `serie`, `correlativo`, `fecha_desde`, `fecha_hasta`, `sunat_status`, `client_num_doc`, `sucursal_id`, `con=items,payments`, `por_pagina` | — | Lista paginada (`meta`) | — (conciliación) | Comprobantes | Conciliación diaria |
| F14 | Gestión de rechazados | ✅ | `GET /facturas?sunat_status=rechazado`, `PUT /{tipo}/{id}` (corrige y **reenvía automáticamente**; solo si no está aceptado) | campos a corregir (parcial; **guías: payload completo**) | Documento actualizado | electronic_documents (revision), document_logs | Comprobantes › Rechazados | La venta queda “con comprobante observado” |
| F15 | Reintento de envío | ✅ | `POST /{tipo}/{id}/reenviar` («no duplica si ya fue aceptado») | — | — | document_logs | Botón «Reintentar» | — |
| F16 | Resumen diario (RC) | ✅ | `POST /resumenes` (`fecha_resumen`; `anular[]` para anular boletas aceptadas), `GET /resumenes`, `/{id}/estado`, `/xml`, `/cdr`, `/enviar` | fecha_resumen, anular[{id, motivo}] | Resumen con estado por boleta | daily_summaries, daily_summary_items | Facturación › Resúmenes | Boletas `solo_registro` |
| F17 | Comunicación de baja (RA) | ✅ | `POST /anulaciones` (`detalles[]`), `GET`, `/{id}`, `/estado`, `/xml`, `/cdr`, `/enviar` | fecha_generacion, fecha_comunicacion, detalles[{tipo_documento, serie, correlativo, motivo}] | RA con ticket/estado | voided_communications, voided_communication_items | Comprobantes › Anular | Revierte venta, stock y caja |
| F18 | Anulación de comprobantes | ✅ por tres vías | Facturas, NC, ND → RA; boletas → RC con `anular[]`; fuera de plazo → NC motivo 01 | — | — | — | Asistente «Anular comprobante» | — |
| F19 | Gestión de certificados | ✅ parcial | `POST /registro` (alta), `POST /empresa/certificado` (reemplazo) | archivo .pfx + contraseña | — | certificates (solo metadatos) | Configuración › Certificados | — |
| F20 | Consulta de catálogos SUNAT | ✅ parcial | Ubigeo (`/catalogos/ubigeo/*`), productos SUNAT cat. 25 (`/catalogos/producto-sunat*`) | q, segmento, familia, clase | Listas | ubigeos, products.sunat_product_code | Selectores | Clientes, sucursales, guías, productos |
| F21 | Validaciones tributarias | ⚠️ internas de la API | No hay endpoint «validar sin emitir». Las valida la API al crear (errores 422) | — | — | — | — | Hay que replicar validaciones mínimas en el backend |
| F22 | Documentos relacionados | ✅ en el payload | `doc_afectado_*` (NC/ND), `guias[]` (factura → guía), `anticipos[]`, `doc_relacionado` (GRT) | — | — | electronic_documents.related_document_id, document_relations | — | — |
| F23 | Consulta DNI/RUC | ✅ | `GET /buscar-documento?tipo=&numero=` («local o SUNAT») | tipo (1, 4, 6, 7, 0), numero | Datos de la persona o empresa | customers, customer_lookups | Clientes, POS | — |
| F24 | Empresa: perfil, régimen e IGV | ✅ | `GET/PUT /empresa`, `tax_regime` (general, rer, mype, rus), `nrus_categoria`, `igv_rate_override`, `tasa_igv_vigente` (respuesta) | — | Perfil completo | companies, company_settings | Configuración › Empresa | **Define la tasa de IGV de todo el sistema** |
| F25 | Sucursales | ✅ **CRUD completo** | `POST/GET /sucursales`, `GET/PUT/DELETE /sucursales/{id}` | nombre, cod_local (4 dígitos, único; "0000" = principal), direccion, ubigeo, es_principal, telefono, email | — | establishments | Configuración › Sucursales | Almacenes, cajas, series |
| F26 | Series y correlativos | ✅ **administrados por la API** | `POST /series` (lote), `POST /series/init-defaults`, `GET /series`, `GET/PUT/DELETE /series/{id}` | tipo, serie, sucursal_id, correlativo_inicial, is_active | — | document_series | Configuración › Series | Toda emisión |
| F27 | Credenciales | ✅ | `GET /empresa/credenciales`, `POST /empresa/credenciales/regenerar`, `POST /credenciales/recuperar(/verificar)` | ruc o email; token | Nuevo par key/secret | api_integrations | Configuración › Integración | Todo el sistema |
| F28 | Suscripción y cupo | ✅ | `GET /planes`, `GET /suscripcion`, `GET /suscripcion/uso`, `GET /suscripcion/pagos`, `POST/PUT` alta/cambio/cancelación | — | Plan y uso | — (caché) | Configuración › Suscripción | Bloqueo preventivo de emisión sin cupo |
| F29 | Estado de SUNAT | ✅ | `GET /sunat/estado` (disponible, circuit closed/open/half_open, fallas, entorno), `GET /api/health` | — | — | api_connection_logs | Barra de estado | Pausa de la cola |
| F30 | Webhook de la API hacia el sistema | ⚠️ parcial | Se configura con `webhook_url` en `PUT /empresa`. **Payload, eventos y firma NO documentados** | — | — | webhook_events | — | Acelera la actualización de estados |
| F31 | Panel y reportes de la API | ✅ | `/panel/*` (11), `/reportes/*` (7 rutas; `formato=excel\|pdf\|json`), `/comprobantes/exportar-zip` | fecha_desde, fecha_hasta, tipos[], estado_sunat | JSON, Excel, PDF o ZIP | report_exports | Reportes › Fiscales | Complementa los reportes locales |
| F32 | Cotizaciones y notas de venta | ✅ (internos, no van a SUNAT) | `/cotizaciones`, `/notas-venta` | — | — | — | — | **Se resuelven en local** para no duplicar |
| F33 | SIRE (RCE compras) | ✅ 38 solicitudes | `/sire/*` | periodo AAAAMM, tickets | — | — | — | Fuera del alcance inicial |
| F34 | Retenciones (20), percepciones (40), reversiones (RR) | ✅ | `/retenciones`, `/percepciones`, `/reversiones` | — | — | — | — | Fuera del alcance inicial (solo agentes designados) |
| F35 | Liquidaciones de compra (04) | ✅ | `/liquidaciones-compra*` | — | — | — | — | Fuera del alcance inicial |
| F36 | Emisión en contingencia | ⚠️ solo nombrada | #64 «Factura con contingencia» solo envía `enviar_automatico:false`; **no hay campo de serie de contingencia (0001…) ni flujo propio** | — | — | — | — | Ver pendientes |

## 3. Funcionalidades que **no** ofrece la API y que construye el sistema

| Funcionalidad | Motivo | Dónde se diseña |
|---|---|---|
| Usuarios, roles, permisos y auditoría del POS | La API autentica empresas, no usuarios | 06, 07 |
| Productos, categorías, precios, códigos de barras e imágenes | No hay endpoints de productos en la colección. El plan menciona «inventario_basico», pero no hay rutas | 04, 07 |
| Almacenes, stock, kardex, ajustes y transferencias | Sin endpoints | 04, 07 |
| Caja: apertura, cierre, arqueo y movimientos | Sin endpoints | 04, 07 |
| Venta (carrito, descuentos, pagos mixtos) | La API recibe un comprobante, no una venta con carrito ni medios de pago mixtos | 04, 08 |
| Dashboard comercial (utilidad, stock, ticket promedio) | `/panel` solo conoce comprobantes | 04 |
| Reportes de inventario y de caja | Sin endpoints | 04 |
| Cálculo previo de totales en la UI | La API calcula al emitir; el POS necesita mostrar los totales antes | 04 §Cálculo |
| Cola, idempotencia y reconciliación del lado del sistema | Hacen falta para no duplicar comprobantes ante timeouts | 05, 11 |
| Diferencias y confirmación en la sincronización (empresa, sucursales, series) | La API solo entrega el estado actual | 05 |
| Almacenamiento local de XML, CDR y PDF | La API los entrega bajo demanda; el sistema guarda copia para trazabilidad | 07 |

## 4. Dependencias entre operaciones (orden obligatorio)

```mermaid
flowchart LR
  A[POST /registro<br/>o credenciales existentes] --> B[GET /empresa<br/>valida credenciales]
  B --> C[PUT /empresa<br/>régimen / datos]
  B --> D[POST /empresa/certificado]
  B --> E[GET/POST /sucursales]
  E --> F[GET/POST /series<br/>sucursal_id]
  F --> G[POST /facturas · /boletas]
  D --> G
  G -->|enviar_automatico=false| H[POST /{tipo}/{id}/enviar]
  G --> I[GET /{tipo}/{id}<br/>estado]
  H --> I
  I -->|rechazado| J[PUT /{tipo}/{id}<br/>corrige y reenvía]
  I -->|aceptado| K[GET xml / cdr / pdf]
  I -->|aceptado ≤7 días| L[POST /anulaciones RA]
  I -->|aceptado| M[POST /notas-credito · /notas-debito]
  G -->|boleta solo_registro| N[POST /resumenes RC]
  N --> O[GET /resumenes/{id}/estado]
  I -->|boleta aceptada| P[POST /resumenes con anular]
```

## 5. Inconsistencias, duplicados y vacíos de la colección

### 5.1 Duplicados

| Caso | Solicitudes | Tratamiento |
|---|---|---|
| `GET /empresa` repetido («… Copy») | #3, #4, #38 | Usar uno solo |
| Carpeta 12 «Envío manual» repite los `/enviar` de cada tipo | #184–#192 duplican #66, #102, #113, #127, #162, #144, #155, #276, #283 | Un único `SunatDispatchService::send()` |
| Carpeta 13 «Actualizar documentos» repite `PUT` | #193–#198 frente a #75, #96, #118, #131, #165 | Ídem |
| `/reenviar` es alias de `/enviar` | #67, #103, #114, #128, #326 | Usar solo `/enviar` |
| Alias `/api/sunat/*` | #335–#346 | No usar |
| Percepción en factura frente a comprobante de percepción | #277–#279 frente a #280–#282 | Fuera de alcance |
| `PUT /empresa` usado para régimen | #33–#37 frente a #5 | Un formulario con dos secciones |

### 5.2 Inconsistencias (a confirmar con el proveedor)

| # | Inconsistencia | Riesgo | Decisión provisional |
|---|---|---|---|
| I-1 | Parámetro de PDF `formato=a4` (#78, #329) frente a `format=` (resto) | PDF en formato por defecto | Enviar `format`; confirmar si `formato` es alias |
| I-2 | Paginación `por_pagina` frente a `per_page` (#267, #284) | Paginación ignorada | Encapsular en el cliente HTTP por recurso |
| I-3 | #8 y #9 (credenciales) tienen la descripción de «buscar documento» | Documentación engañosa | Ignorar esa descripción |
| I-4 | #17, #30, #301 y #307 describen «Corrige los datos del comprobante…» para sucursales, clientes, cotizaciones y notas de venta | Ídem | Ídem |
| I-5 | #22 dice «las series no se eliminan, solo se desactivan», pero #24 es `DELETE /series/{id}` | Se pierde la trazabilidad de la numeración | El sistema **solo desactiva** series con documentos; `DELETE` solo para series sin uso y con confirmación |
| I-6 | #85 «Boleta básica (DNI, contado)» lleva `tip_afe_igv:"20"` (exonerado) y `solo_registro:true` | Ejemplo engañoso | Ninguna |
| I-7 | #88 dice `tax_regime=nrus`, pero los valores válidos son `general, rer, mype, rus` | Valor inválido | Usar `rus` |
| I-8 | #109 «devolución parcial» usa `cod_motivo:"06"` (devolución total, según el propio catálogo de la carpeta 6) | NC con motivo erróneo | Usar 07 para devolución por ítem |
| I-9 | #124 «Penalidad» usa `cod_motivo:"02"`; según la carpeta 7, penalidades = `03` | ND con motivo erróneo | Usar 03 |
| I-10 | #280 dice «2 % combustible» y #281 dice «Régimen 02 = Combustible. Tasa 2 %» con `tasa:1`; #278 dice «1 % combustible» | Confusión de tasas (cat. 22) | Fuera de alcance; confirmar si se activa |
| I-11 | #53 detracción: `monto 37.76` es el 4 % de 944 (valor de venta sin IGV), pero el ítem tiene `precio_unitario 1000` con IGV incluido; la detracción SUNAT se calcula sobre el **importe total** (1000 → 40.00) | Detracción mal calculada | El sistema calcula la detracción sobre el total y deja que la API valide; confirmar |
| I-12 | #315–#317 (producto SUNAT) tienen descripciones de **ubigeo** | Documentación | Ignorar |
| I-13 | #205 `exportar-zip`: descripción copiada de `consultar-cdr` y `GET` con body | Documentación | Solo query |
| I-14 | #340 «Emitir boleta (alias)» usa serie `F001` y cliente RUC | Ejemplo inválido | No se usan alias |
| I-15 | #89 título «MYPE Restaurantes (10.5 % en 2026)», pero la descripción dice «ej. 8 o 10.5» | Tasa reducida (Ley 31556 y modificatorias) incierta | La tasa se toma **siempre** de `tasa_igv_vigente` de `GET /empresa`, nunca fija en código |
| I-16 | IDs fijos en URLs (#99 `/boletas/72/cdr`, #102 `/boletas/15/enviar`, etc.) junto a variables `{{id_*}}` | Ninguno | — |
| I-17 | #158 y #159 usan el indicador `M1L` con 200 kg y 15 bultos (#159) | Ejemplo atípico | Validar el indicador M1/L en la UI |
| I-18 | #1 `POST /registro` envía `plan` y `entorno`; #5 acepta `entorno`; #346 (alias) usa `environment` | Nomenclatura dispar | Usar `entorno` |
| I-19 | #87 consumidor final: `tipo_doc:"0"`, `num_doc:"99999999"` | Convención propia de la API | Reproducir tal cual para boletas menores al umbral |

### 5.3 Vacíos (información faltante)

| ID | Faltante | Impacto | Cómo se resuelve |
|---|---|---|---|
| G-1 | **No hay ejemplos de respuesta** en ninguna solicitud | No se conocen los nombres exactos de `datos` (id, número, hash, códigos SUNAT, enlaces) | Fase 1: ejecutar en beta las ~40 rutas adoptadas y guardar fixtures JSON versionados en `tests/Fixtures/SunatApi/` |
| G-2 | La documentación `documentacion/README.md` y los archivos `01-Configuracion.md`…`17-Sire.md` se referencian, pero no se entregaron | Faltan esquemas, campos obligatorios y catálogos completos | Pedírsela al proveedor (el propio usuario) |
| G-3 | **Idempotencia**: #335 menciona «stack de idempotencia» sin cabecera documentada | Riesgo de duplicar comprobantes ante un timeout | Confirmar si existe `Idempotency-Key`. Si no existe, usar el modo de correlativo explícito (05 §4) |
| G-4 | Webhook: eventos, payload, firma y reintentos | No se puede confiar en él sin verificación | Usarlo solo como **señal**: al recibirlo se consulta `GET /{tipo}/{id}` |
| G-5 | No hay `GET /resumenes/{id}` (solo `/estado`), ni `GET /notas-debito?filtros` documentados, ni `GET /series?sucursal_id` | Menor | Usar `/estado`; filtrar en local |
| G-6 | No hay endpoint de «estado» para facturas, boletas y notas (sí para guías, RC y RA) | — | `GET /{tipo}/{id}` + `GET /consultar-cpe` |
| G-7 | Contingencia: falta serie de contingencia y motivo | No se puede emitir en contingencia formal | Fuera de alcance; usar `enviar_automatico:false` y cola |
| G-8 | Códigos HTTP y catálogo de errores de negocio | Manejo de errores genérico | Fixtures de error en la Fase 1 |
| G-9 | `GET /empresa` no muestra los campos de respuesta (se nombran `tax_regime`, `tasa_igv_vigente`, plan, contadores y certificado) | Mapeo de la sincronización | Fixture en la Fase 1 |
| G-10 | Fecha de vencimiento del certificado: no se sabe si `GET /empresa` la devuelve | Alertas de vencimiento | Si no la devuelve, pedir la fecha al subir el certificado (metadato local) |
| G-11 | No se documenta si la API **rechaza un correlativo duplicado** ni si su contador avanza al recibir un correlativo explícito | Concurrencia | Prueba P-CORR-1 en la Fase 1 |
| G-12 | Límites de tasa (rate limiting) | Emisiones en ráfaga | Limitador de la cola (05 §6) |
| G-13 | Ubigeo: `region_id`/`provincia_id` (#313, #314) frente al ubigeo de 6 dígitos del payload | Mapeo | Fixture |

## 6. Reglas tributarias SUNAT relevantes (deducidas de la colección y de la normativa vigente)

| Regla | Fuente | Implementación en el sistema |
|---|---|---|
| Factura solo a cliente con RUC (`tipo_doc 6`), salvo exportación (`0200` con `tipo_doc 0`) | Ejemplos #46–#65, #50; normativa | Validación en `IssueDocumentRequest` y en el POS (selector de comprobante) |
| Boleta: identificación obligatoria desde un umbral (S/ 700 según la descripción de #87) | #87 | Regla configurable en `company_settings.boleta_identification_threshold` |
| Nuevo RUS solo emite boletas, IGV 0, `tipo_operacion 0113` automático | #35, #88 | Si `tax_regime=rus` se ocultan factura y notas y no se calcula IGV |
| Tasa de IGV según régimen o `igv_rate_override` | #33–#38, #89 | `company_settings.igv_rate` sincronizado de `tasa_igv_vigente` |
| Afectación del IGV, cat. 07: 10 gravado; 11–17 gravado gratuito (17 = IVAP); 20 exonerado; 21 exonerado gratuito; 30 inafecto; 31–37 inafecto gratuito; 40 exportación | #46–#63 | `products.igv_affectation_code` |
| Venta a crédito: cuotas con fecha y monto que suman el total | #48 | `sale_installments`, validación de la suma |
| Detracción (SPOT): bloque `detraccion` (tipo_operacion 1001, cod_bien, cuenta, %, monto) | #53 | Fase 8 (opcional por producto: `products.detraction_code`) |
| ICBPER por bolsa (`factor_icbper`) | #58, #63 | `products.icbper_applies` |
| ISC (`porcentaje_isc`, `tip_sis_isc`) | #59 | Fuera del MVP (opcional) |
| NC/ND: misma moneda que el documento afectado; series FC/BC y FD/BD | #110, #111, #125 | Validación |
| Comunicación de baja: facturas, NC y ND aceptadas, plazo de 7 días | Carpeta 9 | `VoidingService` controla el plazo; fuera de plazo propone NC 01 |
| Boletas aceptadas se anulan por RC (no por RA), plazo de 7 días | #136 | Ídem |
| RC: del mismo día hasta 7 días después | Carpeta 8 | Job diario `SendDailySummariesJob` |
| `cod_local` "0000" = domicilio fiscal | #13 | `establishments.cod_local` único por empresa |
| Documento aceptado es inmutable (PUT prohibido) | Carpeta 13 | El sistema bloquea la edición; solo NC/ND o anulación |
