# 04 · Diseño funcional del sistema

Corresponde a la sección 5 y al entregable 6. Para cada módulo se indica **[API]** si usa endpoints de la API y **[Local]** si es lógica propia del sistema.

## Mapa de módulos

```mermaid
flowchart TB
  subgraph Núcleo
    CFG[Configuración e integración API<br/>empresa · sucursales · series · certificados]
    SEC[Usuarios, roles y permisos]
  end
  subgraph Maestros
    PRD[Productos y categorías]
    CLI[Clientes]
  end
  subgraph Operación
    POS[Ventas / POS]
    CAJ[Caja]
    INV[Inventario y kardex]
    FAC[Facturación electrónica<br/>CPE · NC · ND · RC · RA · Guías]
  end
  subgraph Análisis
    DSH[Dashboard]
    REP[Reportes]
  end
  CFG --> FAC
  CFG --> POS
  SEC --> POS
  PRD --> POS
  CLI --> POS
  POS --> CAJ
  POS --> INV
  POS --> FAC
  FAC --> INV
  FAC --> CAJ
  POS --> DSH
  FAC --> DSH
  INV --> REP
  CAJ --> REP
  FAC --> REP
```

## 5.1 Dashboard [Local + API opcional]

| Indicador | Cálculo (MySQL) |
|---|---|
| Total de ventas, del día, de la semana y del mes | `SUM(sales.total)` con `status IN (completada)` por rango (zona `America/Lima`), separado por moneda |
| Total de ingresos | `SUM(payments.amount)` confirmados en el rango (es distinto de ventas cuando hay crédito) |
| Facturas y boletas emitidas | `COUNT(electronic_documents)` por `document_type` y `sunat_status=aceptado` |
| Comprobantes pendientes | `sunat_status IN (pendiente, enviado)` o `status IN (por_emitir, enviando, requiere_revision)` |
| Comprobantes rechazados | `sunat_status = rechazado` sin resolver |
| Productos más vendidos | `sale_items` agrupado por producto (cantidad y monto) |
| Últimas ventas | Las 10 últimas con su estado de comprobante |
| Gráficos | Ventas diarias de 30 días (área), ventas por método de pago (barras), por sucursal (barras) y por tipo de comprobante (donut) |
| Alertas | Stock bajo mínimo, caja abierta más de 24 h, rechazos, RC pendientes cerca del plazo de 7 días, certificado por vencer y cupo del plan |
| Estado fiscal (opcional) | `GET /panel/estado-sunat` y `GET /sunat/estado` con caché de 5 min |

Filtros: sucursal (según permiso), rango de fechas y moneda. Las consultas se agregan en `DashboardQueryService` con caché de 60 s por empresa y sucursal.

## 5.2 Productos [Local + API de catálogos]

- Datos: código interno (único por empresa), código de barras (único por empresa, opcional, admite varios en `product_barcodes`), nombre, descripción, categoría y subcategoría (`categories.parent_id`), unidad de medida (cat. 03 SUNAT: `NIU`, `ZZ`, `KGM`…), **tipo** (bien o servicio; los servicios no controlan stock), código SUNAT cat. 25 (búsqueda con `GET /catalogos/producto-sunat?q=`), afectación del IGV (cat. 07), ICBPER sí/no, precio de compra, precio de venta (**con IGV incluido**, como espera la API), listas de precios diferenciadas (`price_lists`: minorista, mayorista, etc. + `product_prices`), precio mínimo, stock mínimo por almacén, controla stock sí/no, imágenes (varias, una principal), estado activo/inactivo y eliminación lógica.
- Reglas: no se elimina físicamente un producto con movimientos o ventas (`SoftDeletes`); al desactivarlo deja de aparecer en el POS; cambiar la afectación del IGV no altera ventas pasadas porque los ítems guardan una copia.

## 5.3 Clientes [Local + API de consulta]

- Tipos de documento (cat. 06): `1` DNI, `6` RUC, `4` carné de extranjería, `7` pasaporte, `0` otros (consumidor final).
- Persona natural: nombres y apellidos. Persona jurídica: razón social y nombre comercial. Además: direcciones múltiples (`customer_addresses`, una fiscal), correo (para envío del comprobante), teléfono, estado, lista de precios asignada, límite de crédito y días de crédito.
- **Consulta DNI/RUC:** `GET /buscar-documento?tipo=&numero=` → se muestra en un Dialog de revisión → el usuario confirma → se guarda. Se validan antes: formato (DNI 8 dígitos; RUC 11 dígitos con **dígito verificador** módulo 11), estado y condición del RUC si la respuesta los trae, y que no esté duplicado en la empresa. Cada consulta se registra en `customer_lookups` (sin datos sensibles extra).
- Historial de compras: ventas, comprobantes, saldo pendiente y última compra.
- Directorio de clientes de la API (`/clientes`): **no se sincroniza** por defecto. La emisión envía el cliente embebido (`cliente{}`), así el maestro vive solo en MySQL y no hay duplicidad.

## 5.4 Ventas / POS [Local → API]

**Flujo de pantalla:** se elige el tipo de comprobante (Boleta / Factura / Nota de venta interna) → se selecciona el cliente (Combobox con búsqueda + alta rápida con consulta DNI/RUC; consumidor final por defecto en boleta) → se buscan productos (Command: código, barras con lector, nombre) → carrito (cantidad, precio según lista, descuento por línea en % o monto, con permiso para bajar del precio mínimo) → descuento global → totales en tiempo real → cobro (Dialog: métodos mixtos, vuelto, crédito con cuotas) → confirmación → emisión → impresión (ticket 80/58 mm o A4).

**Estados de la venta:** `borrador` → `completada` → (`anulada` | `devuelta_parcial` | `devuelta_total`). Además lleva un estado de cobro (`pagada`, `parcial`, `pendiente`) y un estado del comprobante (que vive en `electronic_documents`).

**Cálculo tributario (replica la API; regla de oro: el comprobante manda):**

| Concepto | Fórmula por línea (precio con IGV, tasa `t` de `company_settings.igv_rate`) |
|---|---|
| Valor unitario | `vu = precio_unitario / (1 + t)` si la afectación es 10 o 17 (17 = IVAP con su tasa); `vu = precio_unitario` si es 20, 30 o 40 |
| Descuento de línea | Se aplica sobre la base: `desc_base = desc_con_igv / (1 + t)` |
| Base (valor de venta) | `base = round(vu × cantidad − desc_base, 2)` |
| IGV | `igv = importe − base`, con `importe = round(precio × cantidad − descuento, 2)` y `base = round(importe / (1 + t), 2)` (gravadas); 0 en el resto. *Decisión de la Fase 7: así el total es exactamente el precio mostrado; difiere de `round(base × t, 2)` en 0.01 como máximo. A confirmar en beta.* |
| ICBPER | `cantidad × factor_icbper` (factor del año, configurable) |
| Total de línea | `base + igv + icbper` |
| Gratuitas (11–16, 21, 31–37) | Total 0; se informa `mto_valor_unitario` y se acumula en «operaciones gratuitas» |
| Totales | Op. gravadas, exoneradas, inafectas, exportación, gratuitas, descuentos globales (cod. 02 afecta la base / 03 no la afecta), IGV, ICBPER, total, redondeo |

Para evitar inconsistencias:
1. Los importes se guardan como `DECIMAL(14,2)` y los valores unitarios como `DECIMAL(16,6)`. En PHP se calcula con `brick/math` (BigDecimal), nunca con `float`.
2. El frontend calcula **solo para mostrar**; el backend (`SaleCalculator`) recalcula y es el que vale.
3. Al recibir la respuesta de la API se comparan los totales devueltos con los de la venta. Si la diferencia supera 0.01 se marca `electronic_documents.totals_mismatch = true` y aparece una alerta. Para el cliente, el comprobante aceptado es el documento válido.
4. Pruebas con *golden files*: cada ejemplo de la colección (#46–#63) se convierte en un caso del calculador (11 §2).

**Pagos:** `payment_methods` configurables (efectivo, tarjeta débito/crédito, Yape/Plin, transferencia, crédito). Se admiten pagos mixtos (varias filas en `payments`). Solo el efectivo genera vuelto. Cada pago en efectivo o tarjeta en el POS crea un `cash_movement` en la sesión de caja abierta. En una venta a crédito se generan `sale_installments` que se envían como `cuotas[]` (con `forma_pago = Credito`); la suma de las cuotas debe ser igual al total menos la detracción o retención, si aplican.

## 5.5 Facturación electrónica [API]

| Operación | Comportamiento |
|---|---|
| Emisión (01, 03) | Asíncrona: la venta se confirma y un job emite. El POS muestra el estado en vivo (polling Inertia cada 3 s o al recibir el webhook) |
| NC (07) / ND (08) | Desde el detalle del comprobante aceptado: asistente por motivo (cat. 09 / 10). Prellena los ítems del documento afectado y valida cantidades ≤ lo vendido menos lo ya devuelto |
| Guía de remisión (09) | Desde una venta (prellenada), una transferencia entre almacenes (motivo 04) o en blanco |
| Envío | Automático (por defecto) o manual (`enviar_automatico:false` + botón «Enviar») según `company_settings.auto_send` |
| Estado | `GET /{tipo}/{id}` programado en backoff (30 s, 2 min, 10 min, 1 h…) hasta un estado final; el webhook lo adelanta |
| Descargas | PDF (formato según el punto de venta), XML y CDR: se descargan una vez, se guardan en `document_files` y se sirven desde el disco local |
| Historial | `document_logs`: cada intento, respuesta, corrección y descarga |
| Rechazos | Bandeja «Rechazados» con el mensaje de SUNAT. Acciones: corregir (`PUT`, reenvío automático) o anular la venta (si no se puede corregir) |
| Reintentos | Controlados (11 §3); nunca crean un documento nuevo |
| Resumen diario | Si la empresa usa boletas por resumen: el job diario agrupa las `solo_registro` del día; también se lanza manualmente |
| Anulación | Asistente: elige automáticamente RA (factura/NC/ND ≤ 7 días), RC con anulación (boleta ≤ 7 días) o NC motivo 01 (fuera de plazo) |

## 5.6 Inventario [Local]

- Almacenes por sucursal (uno predeterminado por sucursal para el POS).
- `product_stocks` (stock actual por producto y almacén, reservado, mínimo) y `stock_movements` como **libro mayor inmutable** (kardex): tipo (`venta`, `devolucion_venta`, `compra`, `ajuste_positivo`, `ajuste_negativo`, `transferencia_salida`, `transferencia_entrada`, `inventario_inicial`), cantidad con signo, costo unitario, saldo de cantidad, costo promedio ponderado y origen polimórfico (venta, ajuste, transferencia, NC).
- Entradas (inventario inicial y compras simples), salidas (mermas), ajustes con motivo y aprobación (`inventory_adjustments`), transferencias con estados `borrador → enviada → recibida` (con guía de remisión motivo 04 opcional).
- **Consistencia:** la venta descuenta stock en la **misma transacción** que confirma la venta (`SELECT … FOR UPDATE` sobre `product_stocks`). La política de stock negativo es configurable por empresa (permitir / bloquear). Una NC por devolución (motivos 06/07) reingresa el stock cuando la NC es aceptada. Una anulación (RA/RC) reingresa todo el stock cuando es aceptada.
- Alertas de stock mínimo (notificación + widget del dashboard).

## 5.7 Caja [Local]

- `cash_registers` (cajas físicas por sucursal), `cash_sessions` (apertura con monto inicial y usuario; una sola sesión abierta por caja y una por usuario), `cash_movements` (ingreso por venta, egreso por devolución, ingresos y egresos manuales con concepto, retiros), `cash_counts` (arqueo por denominación de billetes y monedas PEN).
- Cierre: esperado = inicial + ingresos en efectivo − egresos en efectivo; contado = arqueo; diferencia = contado − esperado (con justificación obligatoria si ≠ 0). Resumen por método de pago. PDF del cierre.
- Regla: no se registran ventas con pago en el POS sin una sesión abierta (las ventas a crédito puro sí, si el permiso lo permite).

## 5.8 Reportes [Local + API]

| Reporte | Fuente | Exportación |
|---|---|---|
| Ventas por rango, vendedor, sucursal, método de pago y producto | MySQL | Excel / PDF |
| Productos (más y menos vendidos, margen) | MySQL | Excel / PDF |
| Clientes (compras, saldos, antigüedad de deuda) | MySQL | Excel / PDF |
| Inventario (stock valorizado, kardex por producto, bajo mínimo) | MySQL | Excel / PDF |
| Caja (sesiones, diferencias, movimientos) | MySQL | Excel / PDF |
| Comprobantes por tipo, estado y fechas | MySQL | Excel / PDF |
| **Registro de Ventas SUNAT** | `GET /reportes/registro-ventas?formato=excel` (oficial de la API) | Excel / PDF (de la API) |
| Notas, consolidado y cobranzas fiscales | `/reportes/*` | De la API |
| Paquete contable (XML + CDR) | `GET /comprobantes/exportar-zip` | ZIP |

Los reportes pesados se generan en cola (`GenerateReportJob`) y avisan con una notificación y enlace de descarga (`report_exports`).

## 5.9 Usuarios y permisos [Local]

- Roles predefinidos por empresa: **Administrador** (todo), **Supervisor** (ventas, anulaciones, reportes, ajustes de inventario, cierre de cajas de otros), **Vendedor** (POS, clientes, consulta de productos, sus ventas), **Cajero** (POS, caja propia, cobros). Se pueden crear roles personalizados.
- Permisos granulares `modulo.accion`. Ejemplos: `sales.create`, `sales.void`, `sales.discount.override`, `billing.issue`, `billing.retry`, `billing.credit_note`, `billing.void`, `inventory.adjust`, `cash.open`, `cash.close.any`, `settings.integration.manage`, `settings.integration.rotate`, `reports.view.all_branches`, `users.manage`.
- Se aplican en el **backend** (middleware `can:`, Policies y Form Requests) y en la **UI** (prop compartida `auth.permissions` → hook `useCan()` que oculta o deshabilita).
- Historial de actividad: `spatie/laravel-activitylog` para modelos críticos + eventos de seguridad (inicio de sesión, cambio de credenciales, anulaciones).
