# 01 · Inventario completo de endpoints

La colección tiene **351** solicitudes y **228** rutas únicas (método + ruta normalizada), repartidas en **29** carpetas de primer nivel. Además hay 3 subcarpetas de configuración (Sucursales, Series y Clientes, que en la colección figuran como carpetas de primer nivel con el prefijo «-») y 8 subcarpetas en SIRE.

Columna *Uso*: ✅ adoptar · ⚙️ opcional · ⏳ diferir o fuera del alcance inicial · ⛔ no usar.

| N.º | Carpeta | Endpoint | Método | Funcionalidad | Módulo relacionado | Uso |
|---|---|---|---|---|---|---|
| 1 | 01. Configuración inicial | `{{base_url}}/registro` | POST | Registrar empresa (cert PFX) | Configuración › Alta de empresa en la API (asistente opcional) | ✅ |
| 2 | 01. Configuración inicial | `{{base_url}}/planes` | GET | Listar planes (público) | Configuración › Suscripción | ✅ |
| 3 | 01. Configuración inicial | `{{base_url}}/empresa` | GET | GET Empresa (perfil) | Configuración › Integración API (validación) y Datos de empresa | ✅ |
| 4 | 01. Configuración inicial | `{{base_url}}/empresa` | GET | GET Empresa (perfil) Copy | Configuración › Integración API (validación) y Datos de empresa | ✅ |
| 5 | 01. Configuración inicial | `{{base_url}}/empresa` | PUT | PUT Empresa (actualizar datos) | Configuración › Datos de empresa / Régimen tributario | ✅ |
| 6 | 01. Configuración inicial | `{{base_url}}/empresa/logo` | POST | Subir logo de empresa | Configuración › Datos de empresa | ✅ |
| 7 | 01. Configuración inicial | `{{base_url}}/empresa/certificado` | POST | Subir / actualizar certificado SUNAT | Configuración › Certificados digitales | ✅ |
| 8 | 01. Configuración inicial | `{{base_url}}/empresa/credenciales` | GET | API key actual | Configuración › Integración API | ✅ |
| 9 | 01. Configuración inicial | `{{base_url}}/empresa/credenciales/regenerar` | POST | Genera uno nuevo api key y api secret | Configuración › Integración API (rotación) | ✅ |
| 10 | 01. Configuración inicial | `{{base_url}}/empresa` | DELETE | Eliminar empresa | — (NO exponer en el sistema) | ⛔ |
| 11 | 01. Configuración inicial | `{{base_url}}/credenciales/recuperar` | POST | Recuperar credenciales (solicitar) | Configuración › Integración API (recuperación) | ✅ |
| 12 | 01. Configuración inicial | `{{base_url}}/credenciales/recuperar/verificar` | POST | Recuperar credenciales (verificar token) | Configuración › Integración API (recuperación) | ✅ |
| 13 | - Sucursales (CRUD) | `{{base_url}}/sucursales` | POST | Crear sucursal | Configuración › Sucursales y establecimientos | ✅ |
| 14 | - Sucursales (CRUD) | `{{base_url}}/sucursales` | POST | Crear sucursal secundaria | Configuración › Sucursales y establecimientos | ✅ |
| 15 | - Sucursales (CRUD) | `{{base_url}}/sucursales` | GET | Listar sucursales | Configuración › Sucursales y establecimientos | ✅ |
| 16 | - Sucursales (CRUD) | `{{base_url}}/sucursales/1` | GET | Ver sucursal {id} | Configuración › Sucursales y establecimientos | ✅ |
| 17 | - Sucursales (CRUD) | `{{base_url}}/sucursales/1` | PUT | Actualizar sucursal | Configuración › Sucursales y establecimientos | ✅ |
| 18 | - Sucursales (CRUD) | `{{base_url}}/sucursales/2` | DELETE | Eliminar sucursal | Configuración › Sucursales y establecimientos | ✅ |
| 19 | - Series (CRUD) | `{{base_url}}/series` | POST | Crear series (todos los tipos) | Configuración › Series de comprobantes | ✅ |
| 20 | - Series (CRUD) | `{{base_url}}/series` | GET | Listar series | Configuración › Series de comprobantes | ✅ |
| 21 | - Series (CRUD) | `{{base_url}}/series/1` | GET | Ver serie {id} | Configuración › Series de comprobantes | ✅ |
| 22 | - Series (CRUD) | `{{base_url}}/series/1` | PUT | Activar/desactivar serie | Configuración › Series de comprobantes | ✅ |
| 23 | - Series (CRUD) | `{{base_url}}/series/init-defaults` | POST | Crear series por defecto (F001/B001) | Configuración › Series de comprobantes | ✅ |
| 24 | - Series (CRUD) | `{{base_url}}/series/1` | DELETE | Eliminar serie | Configuración › Series de comprobantes | ✅ |
| 25 | - Clientes (CRUD) | `{{base_url}}/clientes` | POST | Crear cliente (RUC) | Clientes (directorio en la API) | ⚙️ |
| 26 | - Clientes (CRUD) | `{{base_url}}/clientes` | POST | Crear cliente persona natural (DNI) | Clientes (directorio en la API) | ⚙️ |
| 27 | - Clientes (CRUD) | `{{base_url}}/clientes` | GET | Listar clientes | Clientes (directorio en la API) | ⚙️ |
| 28 | - Clientes (CRUD) | `{{base_url}}/clientes?buscar=demo` | GET | Buscar cliente por nombre/documento | Clientes (directorio en la API) | ⚙️ |
| 29 | - Clientes (CRUD) | `{{base_url}}/clientes/1` | GET | Ver cliente por id | Clientes (directorio en la API) | ⚙️ |
| 30 | - Clientes (CRUD) | `{{base_url}}/clientes/1` | PUT | Actualizar cliente | Clientes (directorio en la API) | ⚙️ |
| 31 | - Clientes (CRUD) | `{{base_url}}/clientes/1` | DELETE | Eliminar cliente | Clientes (directorio en la API) | ⚙️ |
| 32 | - Clientes (CRUD) | `{{base_url}}/buscar-documento?tipo=6&numero=20601234567` | GET | Buscar documento (RUC/DNI) | Clientes (consulta DNI/RUC) y Guías (destinatario/transportista) | ✅ |
| 33 | 02. Régimen tributario | `{{base_url}}/empresa` | PUT | Cambiar a régimen GENERAL (IGV 18%) | Configuración › Datos de empresa / Régimen tributario | ✅ |
| 34 | 02. Régimen tributario | `{{base_url}}/empresa` | PUT | Cambiar a Régimen MYPE Tributario | Configuración › Datos de empresa / Régimen tributario | ✅ |
| 35 | 02. Régimen tributario | `{{base_url}}/empresa` | PUT | Cambiar a Nuevo RUS (rus) Categoría 1 (S/ 20) | Configuración › Datos de empresa / Régimen tributario | ✅ |
| 36 | 02. Régimen tributario | `{{base_url}}/empresa` | PUT | Cambiar a Nuevo RUS (rus) Categoría 2 (S/ 50) | Configuración › Datos de empresa / Régimen tributario | ✅ |
| 37 | 02. Régimen tributario | `{{base_url}}/empresa` | PUT | Override manual de tasa IGV (avanzado) | Configuración › Datos de empresa / Régimen tributario | ✅ |
| 38 | 02. Régimen tributario | `{{base_url}}/empresa` | GET | Ver régimen y tasa vigente | Configuración › Integración API (validación) y Datos de empresa | ✅ |
| 39 | 03. Suscripción y planes | `{{base_url}}/suscripcion` | GET | Ver suscripción actual | Configuración › Suscripción y uso | ✅ |
| 40 | 03. Suscripción y planes | `{{base_url}}/suscripcion` | POST | Crear / activar suscripción (con trial de 14 días) | Configuración › Suscripción y uso | ✅ |
| 41 | 03. Suscripción y planes | `{{base_url}}/suscripcion` | POST | Crear suscripción pagada | Configuración › Suscripción y uso | ✅ |
| 42 | 03. Suscripción y planes | `{{base_url}}/suscripcion/cambiar-plan` | PUT | Cambiar de plan | Configuración › Suscripción y uso | ✅ |
| 43 | 03. Suscripción y planes | `{{base_url}}/suscripcion/cancelar` | PUT | Cancelar suscripción | Configuración › Suscripción y uso | ✅ |
| 44 | 03. Suscripción y planes | `{{base_url}}/suscripcion/pagos` | GET | Historial de pagos | Configuración › Suscripción y uso | ✅ |
| 45 | 03. Suscripción y planes | `{{base_url}}/suscripcion/uso` | GET | Uso del mes (límites del plan) | Configuración › Suscripción y uso | ✅ |
| 46 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Crear factura básica | Facturación electrónica › Emisión | ✅ |
| 47 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Crear factura, codigo producto | Facturación electrónica › Emisión | ✅ |
| 48 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Crear factura crédito (con cuotas) | Facturación electrónica › Emisión | ✅ |
| 49 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Crear factura exonerada (servicios médicos) | Facturación electrónica › Emisión | ✅ |
| 50 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Crear factura exportación (tipo 0200) | Facturación electrónica › Emisión | ✅ |
| 51 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura inafecta (Tipo 4) | Facturación electrónica › Emisión | ✅ |
| 52 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura gratuita | Facturación electrónica › Emisión | ✅ |
| 53 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura con detracción | Facturación electrónica › Emisión | ✅ |
| 54 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura anticipo | Facturación electrónica › Emisión | ✅ |
| 55 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura descuento global | Facturación electrónica › Emisión | ✅ |
| 56 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura descuento por línea | Facturación electrónica › Emisión | ✅ |
| 57 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura descuento que NO afecta base | Facturación electrónica › Emisión | ✅ |
| 58 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura ICBPER (bolsas plásticas) | Facturación electrónica › Emisión | ✅ |
| 59 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura ISC (impuesto selectivo) | Facturación electrónica › Emisión | ✅ |
| 60 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura IVAP (arroz pilado) | Facturación electrónica › Emisión | ✅ |
| 61 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura + Guía de Remisión | Facturación electrónica › Emisión | ✅ |
| 62 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura compleja (todos los campos) | Facturación electrónica › Emisión | ✅ |
| 63 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura ICBPER + ítem gratuito | Facturación electrónica › Emisión | ✅ |
| 64 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura con contingencia (modo offline) | Facturación electrónica › Emisión | ✅ |
| 65 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas` | POST | Factura envío manual (enviar_automatico=false) | Facturación electrónica › Emisión | ✅ |
| 66 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/{{id_factura}}/enviar` | POST | Enviar a SUNAT (manual) | Facturación › Envío / reintento controlado | ✅ |
| 67 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/1/reenviar` | POST | Reenviar a SUNAT (alias) | Facturación › Envío / reintento controlado | ✅ |
| 68 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/1/pagos` | POST | Registrar pago en factura | Ventas › Cobranzas (sincronización de pagos) | ⚙️ |
| 69 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/1/pagos` | POST | Registrar pago parcial | Ventas › Cobranzas (sincronización de pagos) | ⚙️ |
| 70 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas?sucursal_id=2&por_pagina=15` | GET | Listar facturas | Facturación › Conciliación / búsqueda | ✅ |
| 71 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas?con=items,payments&por_pagina=15` | GET | Listar facturas con items y pagos | Facturación › Conciliación / búsqueda | ✅ |
| 72 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas?sunat_status=rechazado` | GET | Filtrar facturas rechazadas | Facturación › Conciliación / búsqueda | ✅ |
| 73 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas?serie=F001&correlativo=2` | GET | Buscar factura por correlativo | Facturación › Conciliación / búsqueda | ✅ |
| 74 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/{{id_factura}}` | GET | Ver factura por ID | Facturación › Consulta de estado/detalle | ✅ |
| 75 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/1` | PUT | Actualizar factura (corregir y reenviar) | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 76 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/{{id_factura}}/xml` | GET | Descargar XML | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 77 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/{{id_factura}}/cdr` | GET | Descargar CDR (ZIP de SUNAT) | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 78 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/{{id_factura}}/pdf?formato=a4` | GET | Descargar PDF (A4) | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 79 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/{{id_factura}}/pdf?format=a5` | GET | Descargar PDF (A5) | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 80 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/{{id_factura}}/pdf?format=ticket-80` | GET | Descargar PDF (Ticket 80mm) | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 81 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/{{id_factura}}/pdf?format=ticket-58` | GET | Descargar PDF (Ticket 58mm) | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 82 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/1/pagos` | GET | Listar pagos de la factura | Ventas › Cobranzas (sincronización de pagos) | ⚙️ |
| 83 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/1/pagos/1` | DELETE | Eliminar pago | Ventas › Cobranzas (sincronización de pagos) | ⚙️ |
| 84 | 04. Facturas (Tipo 01) | `{{base_url}}/facturas/masivo` | POST | Emisión masiva (hasta 100) | Facturación › Emisión masiva | ⏳ |
| 85 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas` | POST | Boleta básica (DNI, contado) | Facturación electrónica › Emisión | ✅ |
| 86 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas` | POST | Boleta con codigo productos sunat | Facturación electrónica › Emisión | ✅ |
| 87 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas` | POST | Boleta consumidor final (sin DNI) | Facturación electrónica › Emisión | ✅ |
| 88 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas` | POST | Boleta NRUS (tipo_operacion 0113 — auto) | Facturación electrónica › Emisión | ✅ |
| 89 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas` | POST | Boleta MYPE Restaurantes (10.5% en 2026) | Facturación electrónica › Emisión | ✅ |
| 90 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas` | POST | Boleta solo registro (envío vía resumen) | Facturación electrónica › Emisión | ✅ |
| 91 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas` | POST | Boleta envío manual (enviar_automatico=false) | Facturación electrónica › Emisión | ✅ |
| 92 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas` | POST | Boleta con anticipo | Facturación electrónica › Emisión | ✅ |
| 93 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas?por_pagina=15` | GET | Listar boletas | Facturación › Conciliación / búsqueda | ✅ |
| 94 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas?sunat_status=pendiente` | GET | Listar boletas pendientes (para resumen) | Facturación › Conciliación / búsqueda | ✅ |
| 95 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/{{id_boleta}}` | GET | Ver boleta por ID | Facturación › Consulta de estado/detalle | ✅ |
| 96 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/1` | PUT | Actualizar boleta | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 97 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/1` | DELETE | Eliminar boleta (solo si no aceptada) | Facturación › Gestión de boletas no aceptadas | ✅ |
| 98 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/{{id_boleta}}/xml` | GET | Descargar XML | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 99 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/72/cdr` | GET | Descargar CDR | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 100 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/{{id_boleta}}/pdf?format=a4` | GET | Descargar PDF A4 | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 101 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/{{id_boleta}}/pdf?format=ticket-80` | GET | Descargar PDF Ticket 80mm | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 102 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/15/enviar` | POST | Enviar a SUNAT (manual) | Facturación › Envío / reintento controlado | ✅ |
| 103 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/1/reenviar` | POST | Reenviar a SUNAT | Facturación › Envío / reintento controlado | ✅ |
| 104 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/1/pagos` | POST | Registrar pago en boleta | Ventas › Cobranzas (sincronización de pagos) | ⚙️ |
| 105 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/1/pagos` | GET | Listar pagos de boleta | Ventas › Cobranzas (sincronización de pagos) | ⚙️ |
| 106 | 05. Boletas (Tipo 03) | `{{base_url}}/boletas/1/pagos/1` | DELETE | Eliminar pago | Ventas › Cobranzas (sincronización de pagos) | ⚙️ |
| 107 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito` | POST | NC - Anulación total de factura | Facturación electrónica › Emisión | ✅ |
| 108 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito` | POST | NC - Descuento parcial | Facturación electrónica › Emisión | ✅ |
| 109 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito` | POST | NC - Corrección de precio / devolución parcial | Facturación electrónica › Emisión | ✅ |
| 110 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito` | POST | NC - En dólares (USD) | Facturación electrónica › Emisión | ✅ |
| 111 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito` | POST | NC - Anulación de boleta | Facturación electrónica › Emisión | ✅ |
| 112 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito` | POST | NC envío manual (enviar_automatico=false) | Facturación electrónica › Emisión | ✅ |
| 113 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito/1/enviar` | POST | Enviar a SUNAT (manual) | Facturación › Envío / reintento controlado | ✅ |
| 114 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito/1/reenviar` | POST | Reenviar a SUNAT | Facturación › Envío / reintento controlado | ✅ |
| 115 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito?por_pagina=15` | GET | Listar notas de crédito | Facturación › Conciliación / búsqueda | ✅ |
| 116 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito?serie=FC01` | GET | Filtrar NC por documento afectado | Facturación › Conciliación / búsqueda | ✅ |
| 117 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito/{{id_NC}}` | GET | Ver NC por ID | Facturación › Consulta de estado/detalle | ✅ |
| 118 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito/1` | PUT | Actualizar NC rechazada | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 119 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito/1/xml` | GET | Descargar XML | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 120 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito/3/cdr` | GET | Descargar CDR | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 121 | 06. Notas de Crédito (Tipo 07) | `{{base_url}}/notas-credito/{{id_NC}}/pdf?format=a4` | GET | Descargar PDF | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 122 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito` | POST | ND — Intereses por mora | Facturación electrónica › Emisión | ✅ |
| 123 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito` | POST | ND — Aumento de valor | Facturación electrónica › Emisión | ✅ |
| 124 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito` | POST | ND — Penalidad | Facturación electrónica › Emisión | ✅ |
| 125 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito` | POST | ND — Sobre boleta | Facturación electrónica › Emisión | ✅ |
| 126 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito` | POST | ND envío manual | Facturación electrónica › Emisión | ✅ |
| 127 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito/1/enviar` | POST | Enviar a SUNAT (manual) | Facturación › Envío / reintento controlado | ✅ |
| 128 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito/1/reenviar` | POST | Reenviar a SUNAT | Facturación › Envío / reintento controlado | ✅ |
| 129 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito?por_pagina=15` | GET | Listar notas de débito | Facturación › Conciliación / búsqueda | ✅ |
| 130 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito/1` | GET | Ver ND por ID | Facturación › Consulta de estado/detalle | ✅ |
| 131 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito/1` | PUT | Actualizar ND rechazada | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 132 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito/1/xml` | GET | Descargar XML | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 133 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito/1/cdr` | GET | Descargar CDR | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 134 | 07. Notas de Débito (Tipo 08) | `{{base_url}}/notas-debito/{{id_ND}}/pdf?format=a4` | GET | Descargar PDF | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 135 | 08. Resumen Diario (RC) | `{{base_url}}/resumenes` | POST | Crear resumen diario (envío de boletas pendientes) | Facturación › Resumen diario (RC) de boletas | ✅ |
| 136 | 08. Resumen Diario (RC) | `{{base_url}}/resumenes` | POST | Crear resumen ANULACIÓN (anular boletas aceptadas) | Facturación › Resumen diario (RC) de boletas | ✅ |
| 137 | 08. Resumen Diario (RC) | `{{base_url}}/resumenes` | POST | Resumen envío manual (enviar_automatico=false) | Facturación › Resumen diario (RC) de boletas | ✅ |
| 138 | 08. Resumen Diario (RC) | `{{base_url}}/resumenes?por_pagina=15` | GET | Listar resúmenes | Facturación › Resumen diario (RC) de boletas | ✅ |
| 139 | 08. Resumen Diario (RC) | `{{base_url}}/resumenes?mes=2026-04` | GET | Filtrar por mes | Facturación › Resumen diario (RC) de boletas | ✅ |
| 140 | 08. Resumen Diario (RC) | `{{base_url}}/resumenes?tipo=anulacion` | GET | Filtrar solo anulaciones | Facturación › Resumen diario (RC) de boletas | ✅ |
| 141 | 08. Resumen Diario (RC) | `{{base_url}}/resumenes/{{id_resumen}}/estado` | GET | Consultar estado SUNAT | Facturación › Resumen diario (RC) de boletas | ✅ |
| 142 | 08. Resumen Diario (RC) | `{{base_url}}/resumenes/{{id_resumen}}/xml` | GET | Descargar XML | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 143 | 08. Resumen Diario (RC) | `{{base_url}}/resumenes/1/cdr` | GET | Descargar CDR | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 144 | 08. Resumen Diario (RC) | `{{base_url}}/resumenes/1/enviar` | POST | Enviar a SUNAT (manual) | Facturación › Envío / reintento controlado | ✅ |
| 145 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones` | POST | Anular factura (RA estándar) | Facturación › Comunicación de baja (RA) | ✅ |
| 146 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones` | POST | Anular múltiples documentos en lote | Facturación › Comunicación de baja (RA) | ✅ |
| 147 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones` | POST | Anular nota de crédito | Facturación › Comunicación de baja (RA) | ✅ |
| 148 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones` | POST | Anular envío manual (enviar_automatico=false) | Facturación › Comunicación de baja (RA) | ✅ |
| 149 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones?por_pagina=15` | GET | Listar comunicaciones de baja | Facturación › Comunicación de baja (RA) | ✅ |
| 150 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones?estado=aceptado` | GET | Filtrar por estado | Facturación › Comunicación de baja (RA) | ✅ |
| 151 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones/{{id}}` | GET | Ver comunicación por ID | Facturación › Consulta de estado/detalle | ✅ |
| 152 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones/{{id_anular}}/estado` | GET | Consultar estado en SUNAT | Facturación › Comunicación de baja (RA) | ✅ |
| 153 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones/{{id_anular}}/xml` | GET | Descargar XML de la anulación | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 154 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones/{{id_anular}}/cdr` | GET | Descargar CDR de la anulación | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 155 | 09. Comunicación de Baja (RA / RR) | `{{base_url}}/anulaciones/1/enviar` | POST | Enviar a SUNAT (manual) | Facturación › Envío / reintento controlado | ✅ |
| 156 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision` | POST | GRR — Transporte público | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 157 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision` | POST | GRR — Transporte privado | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 158 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision` | POST | GRR — Vehículo menor M1/L | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 159 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision` | POST | GRR — Entre establecimientos propios | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 160 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision` | POST | GRR — Múltiples conductores | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 161 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision` | POST | GRR envío manual (enviar_automatico=false) | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 162 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision/1/enviar` | POST | Enviar a SUNAT (manual) | Facturación › Envío / reintento controlado | ✅ |
| 163 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision?por_pagina=15` | GET | Listar guías de remisión | Facturación › Conciliación / búsqueda | ✅ |
| 164 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision?sunat_status=aceptado` | GET | Filtrar guías por estado | Facturación › Conciliación / búsqueda | ✅ |
| 165 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision/1` | PUT | Actualizar guía rechazada | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 166 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision/1/xml` | GET | Descargar XML | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 167 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision/1/cdr` | GET | Descargar CDR | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 168 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision/{{id_guia}}/pdf?format=a4` | GET | Descargar PDF | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 169 | 10. Guía Remisión Remitente (Tipo 09) | `{{base_url}}/guias-remision/{{id_guia}}/estado` | GET | Consultar estado SUNAT (vía ticket) | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 170 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision-transportista` | POST | GRT — Transporte estándar (atajo) | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 171 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision` | POST | GRT — Vía endpoint general (tipo_documento=31) | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 172 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision-transportista` | POST | GRT — Subcontratado (yo subcontraté a otro transportista) | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 173 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision-transportista` | POST | GRT — Pagador del flete = tercero | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 174 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision-transportista` | POST | GRT — Múltiples conductores y vehículos secundarios | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 175 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision-transportista` | POST | GRT — DAM (importación/exportación) | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 176 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision-transportista` | POST | GRT — Envío manual | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 177 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision?tipo_documento=31` | GET | Listar GRT | Facturación › Conciliación / búsqueda | ✅ |
| 178 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision/1` | GET | Ver GRT por ID | Facturación › Consulta de estado/detalle | ✅ |
| 179 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision/1/xml` | GET | Descargar XML | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 180 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision/1/cdr` | GET | Descargar CDR | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 181 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision/{{id_guia_t}}/pdf?format=a4` | GET | Descargar PDF | Facturación › Descargas (XML/CDR/PDF) | ✅ |
| 182 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision/{{id_guia_t}}/estado` | GET | Consultar estado SUNAT | Guías de remisión (GRR 09 / GRT 31) | ✅ |
| 183 | 11. Guía Remisión Transportista (Tipo 31) | `{{base_url}}/guias-remision/1/enviar` | POST | Enviar a SUNAT (manual) | Facturación › Envío / reintento controlado | ✅ |
| 184 | 12. Envío Manual a SUNAT | `{{base_url}}/facturas/1/enviar` | POST | POST /facturas/{id}/enviar | Facturación › Envío / reintento controlado | ✅ |
| 185 | 12. Envío Manual a SUNAT | `{{base_url}}/boletas/1/enviar` | POST | POST /boletas/{id}/enviar | Facturación › Envío / reintento controlado | ✅ |
| 186 | 12. Envío Manual a SUNAT | `{{base_url}}/notas-credito/1/enviar` | POST | POST /notas-credito/{id}/enviar | Facturación › Envío / reintento controlado | ✅ |
| 187 | 12. Envío Manual a SUNAT | `{{base_url}}/notas-debito/1/enviar` | POST | POST /notas-debito/{id}/enviar | Facturación › Envío / reintento controlado | ✅ |
| 188 | 12. Envío Manual a SUNAT | `{{base_url}}/guias-remision/1/enviar` | POST | POST /guias-remision/{id}/enviar | Facturación › Envío / reintento controlado | ✅ |
| 189 | 12. Envío Manual a SUNAT | `{{base_url}}/resumenes/1/enviar` | POST | POST /resumenes/{id}/enviar | Facturación › Envío / reintento controlado | ✅ |
| 190 | 12. Envío Manual a SUNAT | `{{base_url}}/anulaciones/1/enviar` | POST | POST /anulaciones/{id}/enviar | Facturación › Envío / reintento controlado | ✅ |
| 191 | 12. Envío Manual a SUNAT | `{{base_url}}/retenciones/1/enviar` | POST | POST /retenciones/{id}/enviar | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 192 | 12. Envío Manual a SUNAT | `{{base_url}}/percepciones/1/enviar` | POST | POST /percepciones/{id}/enviar | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 193 | 13. Actualizar documentos | `{{base_url}}/facturas/1` | PUT | Corregir factura rechazada (cliente) | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 194 | 13. Actualizar documentos | `{{base_url}}/facturas/1` | PUT | Corregir factura rechazada (items) | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 195 | 13. Actualizar documentos | `{{base_url}}/boletas/1` | PUT | Corregir boleta rechazada | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 196 | 13. Actualizar documentos | `{{base_url}}/notas-credito/1` | PUT | Corregir nota de crédito | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 197 | 13. Actualizar documentos | `{{base_url}}/notas-debito/1` | PUT | Corregir nota de débito | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 198 | 13. Actualizar documentos | `{{base_url}}/guias-remision/1` | PUT | Corregir guía de remisión | Facturación › Gestión de rechazos (corrección y reenvío) | ✅ |
| 199 | 14. Consultar CPE / CDR | `{{base_url}}/sunat/estado` | GET | Estado de SUNAT (circuit breaker) | Monitoreo › Estado SUNAT | ✅ |
| 200 | 14. Consultar CPE / CDR | `{{base_url}}/consultar-cpe?ruc_emisor=20100000001&tipo_doc=01&serie=F001&correlativo=1&fecha_emision=2026-04-19&monto_total=118.00` | GET | Consultar CPE — venta propia | Facturación › Verificación de validez (propios y de proveedores) | ✅ |
| 201 | 14. Consultar CPE / CDR | `{{base_url}}/consultar-cpe?ruc_emisor=20987654321&tipo_doc=01&serie=F001&correlativo=100&fecha_emision=2026-04-15&monto_total=590.00` | GET | Consultar CPE — factura de proveedor | Facturación › Verificación de validez (propios y de proveedores) | ✅ |
| 202 | 14. Consultar CPE / CDR | `{{base_url}}/consultar-cpe?ruc_emisor=20100000001&tipo_doc=03&serie=B001&correlativo=10&fecha_emision=2026-04-19&monto_total=35.00` | GET | Consultar CPE — boleta | Facturación › Verificación de validez (propios y de proveedores) | ✅ |
| 203 | 14. Consultar CPE / CDR | `{{base_url}}/consultar-cpe?ruc_emisor=20100000001&tipo_doc=07&serie=FC01&correlativo=1&fecha_emision=2026-04-19&monto_total=118.00` | GET | Consultar CPE — nota de crédito | Facturación › Verificación de validez (propios y de proveedores) | ✅ |
| 204 | 14. Consultar CPE / CDR | `{{base_url}}/consultar-cdr` | POST | Consultar CDR (estado vía CDR) | Facturación › Recuperación de CDR | ✅ |
| 205 | 14. Consultar CPE / CDR | `{{base_url}}/comprobantes/exportar-zip?fecha_desde=2026-05-01&fecha_hasta=2026-05-31&documentos=facturas` | GET | Exportar comprobantes | Reportes › Exportación contable (ZIP) | ✅ |
| 206 | 15. Panel de Control | `{{base_url}}/panel` | GET | Panel completo (vista general) | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 207 | 15. Panel de Control | `{{base_url}}/panel/indicadores` | GET | Indicadores (hoy / semana / mes / año) | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 208 | 15. Panel de Control | `{{base_url}}/panel/estado-sunat` | GET | Estado SUNAT (breakdown de aceptados/rechazados) | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 209 | 15. Panel de Control | `{{base_url}}/panel/cobranzas` | GET | Cobranzas (aging de cuentas por cobrar) | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 210 | 15. Panel de Control | `{{base_url}}/panel/ventas-mensuales` | GET | Ventas mensuales (gráfico 12 meses) | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 211 | 15. Panel de Control | `{{base_url}}/panel/por-sucursal` | GET | Ranking por sucursal | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 212 | 15. Panel de Control | `{{base_url}}/panel/por-moneda` | GET | Desglose por moneda (PEN / USD) | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 213 | 15. Panel de Control | `{{base_url}}/panel/clientes` | GET | Clientes (top + nuevos + recurrentes) | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 214 | 15. Panel de Control | `{{base_url}}/panel/productos` | GET | Productos (top ventas / cantidad) | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 215 | 15. Panel de Control | `{{base_url}}/panel/documentos-recientes` | GET | Documentos recientes (feed últimos 20) | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 216 | 15. Panel de Control | `{{base_url}}/panel/alertas` | GET | Alertas del sistema | Dashboard › Indicadores fiscales (complementario) | ⚙️ |
| 217 | 16. Reportes | `{{base_url}}/reportes/registro-ventas?fecha_desde=2026-04-01&fecha_hasta=2026-04-30` | GET | Registro de Ventas (mensual SUNAT) | Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado) | ✅ |
| 218 | 16. Reportes | `{{base_url}}/reportes/ventas-consolidado?fecha_desde=2026-04-01&fecha_hasta=2026-04-30` | GET | Ventas consolidado | Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado) | ✅ |
| 219 | 16. Reportes | `{{base_url}}/reportes/notas?fecha_desde=2026-04-01&fecha_hasta=2026-04-30` | GET | Reporte de notas (NC + ND) | Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado) | ✅ |
| 220 | 16. Reportes | `{{base_url}}/reportes/cobranzas?fecha_desde=2026-04-01&fecha_hasta=2026-04-30` | GET | Cobranzas (aging) | Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado) | ✅ |
| 221 | 16. Reportes | `{{base_url}}/reportes/documentos-internos?fecha_desde=2026-04-01&fecha_hasta=2026-04-30` | GET | Documentos internos (cotizaciones + notas de venta) | Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado) | ✅ |
| 222 | 16. Reportes | `{{base_url}}/reportes/por-cliente?fecha_desde=2026-04-01&fecha_hasta=2026-04-30&client_num_doc=20512345678` | GET | Por cliente (detalle de un cliente) | Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado) | ✅ |
| 223 | 16. Reportes | `{{base_url}}/reportes/por-sucursal?fecha_desde=2026-04-01&fecha_hasta=2026-04-30` | GET | Por sucursal (ranking) | Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado) | ✅ |
| 224 | 16. Reportes | `{{base_url}}/reportes/registro-ventas?fecha_desde=2026-04-01&fecha_hasta=2026-04-30&formato=excel` | GET | Registro de Ventas — Excel (.xlsx) | Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado) | ✅ |
| 225 | 16. Reportes | `{{base_url}}/reportes/registro-ventas?fecha_desde=2026-04-01&fecha_hasta=2026-04-30&tipos[]=01&tipos[]=03&estado_sunat=aceptado&formato=excel` | GET | Registro de Ventas — filtro por tipo + estado (Excel) | Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado) | ✅ |
| 226 | 17. SIRE (Registro de Compras) › 0. Activación | `{{base_url}}/sire/activar` | POST | Activar SIRE | SIRE (Registro de Compras Electrónico) | ⏳ |
| 227 | 17. SIRE (Registro de Compras) › 0. Activación | `{{base_url}}/sire/desactivar` | POST | Desactivar SIRE | SIRE (Registro de Compras Electrónico) | ⏳ |
| 228 | 17. SIRE (Registro de Compras) › 1. Periodos (5.33) | `{{base_url}}/sire/periodos` | GET | Listar periodos RCE disponibles | SIRE (Registro de Compras Electrónico) | ⏳ |
| 229 | 17. SIRE (Registro de Compras) › 2. RCE Flujo Principal | `{{base_url}}/sire/rce/{{periodo}}/propuesta` | GET | Descargar propuesta (5.34) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 230 | 17. SIRE (Registro de Compras) › 2. RCE Flujo Principal | `{{base_url}}/sire/rce/{{periodo}}/resumen` | GET | Descargar resumen (5.35) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 231 | 17. SIRE (Registro de Compras) › 2. RCE Flujo Principal | `{{base_url}}/sire/rce/constancia?periodo={{periodo}}` | GET | Descargar constancia PDF (5.49) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 232 | 17. SIRE (Registro de Compras) › 2. RCE Flujo Principal | `{{base_url}}/sire/rce/{{periodo}}/aceptar-propuesta` | POST | Aceptar propuesta (5.2) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 233 | 17. SIRE (Registro de Compras) › 2. RCE Flujo Principal | `{{base_url}}/sire/rce/{{periodo}}/registrar-preliminar` | POST | Registrar preliminar (5.4) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 234 | 17. SIRE (Registro de Compras) › 3. Comprobantes locales | `{{base_url}}/sire/rce/{{periodo}}/comprobantes` | GET | Listar comprobantes del periodo | SIRE (Registro de Compras Electrónico) | ⏳ |
| 235 | 17. SIRE (Registro de Compras) › 3. Comprobantes locales | `{{base_url}}/sire/rce/{{periodo}}/comprobantes/1` | GET | Ver comprobante específico | SIRE (Registro de Compras Electrónico) | ⏳ |
| 236 | 17. SIRE (Registro de Compras) › 4. Tickets | `{{base_url}}/sire/tickets` | GET | Listar tickets pendientes | SIRE (Registro de Compras Electrónico) | ⏳ |
| 237 | 17. SIRE (Registro de Compras) › 4. Tickets | `{{base_url}}/sire/tickets/{{num_ticket}}` | GET | Ver ticket específico | SIRE (Registro de Compras Electrónico) | ⏳ |
| 238 | 17. SIRE (Registro de Compras) › 4. Tickets | `{{base_url}}/sire/tickets/{{num_ticket}}/refrescar` | POST | Refrescar estado del ticket | SIRE (Registro de Compras Electrónico) | ⏳ |
| 239 | 17. SIRE (Registro de Compras) › 4. Tickets | `{{base_url}}/sire/tickets/{{num_ticket}}/archivo` | GET | Descargar archivo del ticket (ZIP) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 240 | 17. SIRE (Registro de Compras) › 5. Uploads TUS | `{{base_url}}/sire/rce/{{periodo}}/reemplazar-propuesta` | POST | Reemplazar propuesta (5.3) — JSON | SIRE (Registro de Compras Electrónico) | ⏳ |
| 241 | 17. SIRE (Registro de Compras) › 5. Uploads TUS | `{{base_url}}/sire/rce/{{periodo}}/reemplazar-propuesta` | POST | Reemplazar propuesta (5.3) — Multipart (TXT) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 242 | 17. SIRE (Registro de Compras) › 5. Uploads TUS | `{{base_url}}/sire/rce/{{periodo}}/no-domiciliados` | POST | Cargar No Domiciliados (5.5) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 243 | 17. SIRE (Registro de Compras) › 5. Uploads TUS | `{{base_url}}/sire/rce/{{periodo}}/complementar-propuesta` | POST | Complementar propuesta (5.6) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 244 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/actual/cargar` | POST | Cargar ajustes (5.18/21/24/27) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 245 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/actual/enviar` | POST | Enviar ajustes a SUNAT (5.19/22/25/28) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 246 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/actual/descargar` | GET | Descargar ajustes (5.45-5.48) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 247 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/actual/eliminar` | POST | Eliminar comprobantes del ajuste (5.20/23/26/29) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 248 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/no-domiciliados/cargar` | POST | Cargar ajustes (5.18/21/24/27) — no-domiciliados | SIRE (Registro de Compras Electrónico) | ⏳ |
| 249 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/no-domiciliados/enviar` | POST | Enviar ajustes a SUNAT (5.19/22/25/28) — no-domiciliados | SIRE (Registro de Compras Electrónico) | ⏳ |
| 250 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/no-domiciliados/descargar` | GET | Descargar ajustes (5.45-5.48) — no-domiciliados | SIRE (Registro de Compras Electrónico) | ⏳ |
| 251 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/no-domiciliados/eliminar` | POST | Eliminar comprobantes del ajuste (5.20/23/26/29) — no-domiciliados | SIRE (Registro de Compras Electrónico) | ⏳ |
| 252 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores/cargar` | POST | Cargar ajustes (5.18/21/24/27) — periodos-anteriores | SIRE (Registro de Compras Electrónico) | ⏳ |
| 253 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores/enviar` | POST | Enviar ajustes a SUNAT (5.19/22/25/28) — periodos-anteriores | SIRE (Registro de Compras Electrónico) | ⏳ |
| 254 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores/descargar` | GET | Descargar ajustes (5.45-5.48) — periodos-anteriores | SIRE (Registro de Compras Electrónico) | ⏳ |
| 255 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores/eliminar` | POST | Eliminar comprobantes del ajuste (5.20/23/26/29) — periodos-anteriores | SIRE (Registro de Compras Electrónico) | ⏳ |
| 256 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores-nd/cargar` | POST | Cargar ajustes (5.18/21/24/27) — periodos-anteriores-nd | SIRE (Registro de Compras Electrónico) | ⏳ |
| 257 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores-nd/enviar` | POST | Enviar ajustes a SUNAT (5.19/22/25/28) — periodos-anteriores-nd | SIRE (Registro de Compras Electrónico) | ⏳ |
| 258 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores-nd/descargar` | GET | Descargar ajustes (5.45-5.48) — periodos-anteriores-nd | SIRE (Registro de Compras Electrónico) | ⏳ |
| 259 | 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores | `{{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores-nd/eliminar` | POST | Eliminar comprobantes del ajuste (5.20/23/26/29) — periodos-anteriores-nd | SIRE (Registro de Compras Electrónico) | ⏳ |
| 260 | 17. SIRE (Registro de Compras) › 7. Reconciliación | `{{base_url}}/sire/rce/{{periodo}}/reconciliar` | GET | Reconciliar (síncrono) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 261 | 17. SIRE (Registro de Compras) › 7. Reconciliación | `{{base_url}}/sire/rce/{{periodo}}/reconciliar-async` | POST | Reconciliar async (encola job) | SIRE (Registro de Compras Electrónico) | ⏳ |
| 262 | 17. SIRE (Registro de Compras) › 7. Reconciliación | `{{base_url}}/sire/rce/{{periodo}}/reconciliaciones` | GET | Historial de reconciliaciones | SIRE (Registro de Compras Electrónico) | ⏳ |
| 263 | 17. SIRE (Registro de Compras) › 7. Reconciliación | `{{base_url}}/sire/rce/reconciliaciones/1` | GET | Ver reconciliación específica | SIRE (Registro de Compras Electrónico) | ⏳ |
| 264 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones` | POST | Crear retención (régimen general 3%) | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 265 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones` | POST | Crear retención múltiples documentos | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 266 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones` | POST | Retención envío manual | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 267 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones?per_page=15` | GET | Listar retenciones | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 268 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones?proveedor_num_doc=20987654321` | GET | Filtrar retenciones por proveedor | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 269 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones/3` | GET | Ver retención por ID | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 270 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones/2/xml` | GET | Descargar XML | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 271 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones/2/cdr` | GET | Descargar CDR | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 272 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones/3/pdf?format=a4` | GET | Descargar PDF a4 | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 273 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones/2/pdf?format=a5` | GET | Descargar PDF a5 | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 274 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones/2/pdf?format=ticket-58` | GET | Descargar PDF 58 MM | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 275 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones/2/pdf?format=ticket-80` | GET | Descargar PDF 80 MM | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 276 | 18. Retenciones (Tipo 20) | `{{base_url}}/retenciones/1/enviar` | POST | Enviar a SUNAT (manual) | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 277 | 19. Percepciones (Tipo 40) | `{{base_url}}/facturas` | POST | 0.5% — Entre agentes de percepción | Facturación electrónica › Emisión | ✅ |
| 278 | 19. Percepciones (Tipo 40) | `{{base_url}}/facturas` | POST | 1% — Venta de bienes (combustible, consumo masivo) | Facturación electrónica › Emisión | ✅ |
| 279 | 19. Percepciones (Tipo 40) | `{{base_url}}/facturas` | POST | 2% — Sujeto no designado / consumidor final | Facturación electrónica › Emisión | ✅ |
| 280 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones` | POST | Crear percepción venta interna (2%) | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 281 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones` | POST | Crear percepción combustible (1%) | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 282 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones` | POST | Percepción envío manual | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 283 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones/1/enviar` | POST | Enviar a SUNAT (manual) | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 284 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones?per_page=15` | GET | Listar percepciones | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 285 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones?cliente_num_doc=20987654321` | GET | Filtrar percepciones por cliente | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 286 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones/1` | GET | Ver percepción por ID | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 287 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones/1/xml` | GET | Descargar XML | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 288 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones/1/cdr` | GET | Descargar CDR | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 289 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones/1/pdf?format=a4` | GET | Descargar PDF a4 | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 290 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones/1/pdf?format=a5` | GET | Descargar PDF a5 | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 291 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones/1/pdf?format=ticket-58` | GET | Descargar PDF 58 MM | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 292 | 19. Percepciones (Tipo 40) | `{{base_url}}/percepciones/1/pdf?format=ticket-80` | GET | Descargar PDF 80 MM | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 293 | 20. Reversión (RR) | `{{base_url}}/reversiones` | POST | Reversión de retención | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 294 | 20. Reversión (RR) | `{{base_url}}/reversiones` | POST | Reversión de percepción | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 295 | 20. Reversión (RR) | `{{base_url}}/reversiones` | POST | Reversión múltiple | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 296 | 20. Reversión (RR) | `{{base_url}}/reversiones` | POST | Reversión envío manual | Comprobantes de retención/percepción (solo agentes designados) | ⏳ |
| 297 | 21. Cotizaciones (interno) | `{{base_url}}/cotizaciones` | POST | Crear cotización | Ventas › Cotizaciones | ⛔ |
| 298 | 21. Cotizaciones (interno) | `{{base_url}}/cotizaciones?por_pagina=15` | GET | Listar cotizaciones | Ventas › Cotizaciones | ⛔ |
| 299 | 21. Cotizaciones (interno) | `{{base_url}}/cotizaciones?estado=aceptada` | GET | Filtrar por estado | Ventas › Cotizaciones | ⛔ |
| 300 | 21. Cotizaciones (interno) | `{{base_url}}/cotizaciones/1` | GET | Ver cotización por ID | Ventas › Cotizaciones | ⛔ |
| 301 | 21. Cotizaciones (interno) | `{{base_url}}/cotizaciones/1` | PUT | Actualizar cotización | Ventas › Cotizaciones | ⛔ |
| 302 | 21. Cotizaciones (interno) | `{{base_url}}/cotizaciones/1/estado` | PUT | Cambiar estado de cotización | Ventas › Cotizaciones | ⛔ |
| 303 | 21. Cotizaciones (interno) | `{{base_url}}/cotizaciones/1/pdf?format=a4` | GET | Descargar PDF | Ventas › Cotizaciones | ⛔ |
| 304 | 22. Notas de Venta (interno) | `{{base_url}}/notas-venta` | POST | Crear nota de venta | Ventas › Notas de venta (documento interno) | ⛔ |
| 305 | 22. Notas de Venta (interno) | `{{base_url}}/notas-venta?por_pagina=15` | GET | Listar notas de venta | Ventas › Notas de venta (documento interno) | ⛔ |
| 306 | 22. Notas de Venta (interno) | `{{base_url}}/notas-venta/1` | GET | Ver nota de venta por ID | Ventas › Notas de venta (documento interno) | ⛔ |
| 307 | 22. Notas de Venta (interno) | `{{base_url}}/notas-venta/1` | PUT | Actualizar nota de venta | Ventas › Notas de venta (documento interno) | ⛔ |
| 308 | 22. Notas de Venta (interno) | `{{base_url}}/notas-venta/1/pdf?format=a4` | GET | Descargar PDF | Ventas › Notas de venta (documento interno) | ⛔ |
| 309 | 22. Notas de Venta (interno) | `{{base_url}}/notas-venta/1/pagos` | POST | Registrar pago en nota de venta | Ventas › Notas de venta (documento interno) | ⛔ |
| 310 | 22. Notas de Venta (interno) | `{{base_url}}/notas-venta/1/pagos` | GET | Listar pagos de nota de venta | Ventas › Notas de venta (documento interno) | ⛔ |
| 311 | 22. Notas de Venta (interno) | `{{base_url}}/notas-venta/1/pagos/1` | DELETE | Eliminar pago | Ventas › Cobranzas (sincronización de pagos) | ⚙️ |
| 312 | 23. Catálogos: productos y ubigeo | `{{base_url}}/catalogos/ubigeo/regiones` | GET | Ubigeo — Regiones (25 departamentos) | Catálogos › Ubigeo (selectores de dirección) | ✅ |
| 313 | 23. Catálogos: productos y ubigeo | `{{base_url}}/catalogos/ubigeo/provincias?region_id=15` | GET | Ubigeo — Provincias por región | Catálogos › Ubigeo (selectores de dirección) | ✅ |
| 314 | 23. Catálogos: productos y ubigeo | `{{base_url}}/catalogos/ubigeo/distritos?provincia_id=1501` | GET | Ubigeo — Distritos por provincia | Catálogos › Ubigeo (selectores de dirección) | ✅ |
| 315 | 23. Catálogos: productos y ubigeo | `{{base_url}}/catalogos/producto-sunat?q=ropa` | GET | Búsqueda por texto | Productos › Código de producto SUNAT (cat. 25) | ✅ |
| 316 | 23. Catálogos: productos y ubigeo | `{{base_url}}/catalogos/producto-sunat?q=4321` | GET | Búsqueda por código | Productos › Código de producto SUNAT (cat. 25) | ✅ |
| 317 | 23. Catálogos: productos y ubigeo | `{{base_url}}/catalogos/producto-sunat/78181500` | GET | Validar/detalle con jerarquía completa | Productos › Código de producto SUNAT (cat. 25) | ✅ |
| 318 | 23. Catálogos: productos y ubigeo | `{{base_url}}/catalogos/producto-sunat/segmentos` | GET | 56 segmentos | Productos › Código de producto SUNAT (cat. 25) | ✅ |
| 319 | 23. Catálogos: productos y ubigeo | `{{base_url}}/catalogos/producto-sunat/familias?segmento=78` | GET | Familias del segmento | Productos › Código de producto SUNAT (cat. 25) | ✅ |
| 320 | 23. Catálogos: productos y ubigeo | `{{base_url}}/catalogos/producto-sunat/clases?familia=7818` | GET | Clases de la familia | Productos › Código de producto SUNAT (cat. 25) | ✅ |
| 321 | 23. Catálogos: productos y ubigeo | `{{base_url}}/catalogos/producto-sunat/productos?clase=781815` | GET | Productos de la clase | Productos › Código de producto SUNAT (cat. 25) | ✅ |
| 322 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra` | POST | Crear liquidación de compra | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 323 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra?sunat_status=aceptado&fecha_desde=2026-10-01&fecha_hasta=2026-10-31` | GET | Listar liquidaciones | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 324 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/1` | GET | Ver liquidación | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 325 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/1/enviar` | POST | Enviar a SUNAT | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 326 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/1/reenviar` | POST | Reenviar a SUNAT | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 327 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/1/xml` | GET | Descargar XML | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 328 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/1/cdr` | GET | Descargar CDR | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 329 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/1/pdf?formato=a4` | GET | Descargar PDF | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 330 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/1/pagos` | POST | Registrar pago al vendedor | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 331 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/1/pagos` | GET | Listar pagos | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 332 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/1/pagos/1` | DELETE | Eliminar pago | Ventas › Cobranzas (sincronización de pagos) | ⚙️ |
| 333 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/1/reversion` | POST | Revertir (RR) | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 334 | 24. Liquidaciones de Compra (Tipo 04) | `{{base_url}}/liquidaciones-compra/reporte-retenciones?periodo=2026-10` | GET | Reporte de retenciones (periodo) | Compras › Liquidaciones de compra (tipo 04) | ⏳ |
| 335 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/facturas` | POST | Emitir factura (alias) | — Alias de compatibilidad | ⛔ |
| 336 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/facturas` | GET | Listar facturas (alias) | — Alias de compatibilidad | ⛔ |
| 337 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/facturas/{{id_factura}}/xml` | GET | Descargar XML de factura (alias) | — Alias de compatibilidad | ⛔ |
| 338 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/facturas/{{id_factura}}/pdf` | GET | Descargar PDF de factura (alias) | — Alias de compatibilidad | ⛔ |
| 339 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/facturas/{{id_anular}}/anular` | POST | Anular factura (alias) | — Alias de compatibilidad | ⛔ |
| 340 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/boletas` | POST | Emitir boleta (alias) | — Alias de compatibilidad | ⛔ |
| 341 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/boletas` | GET | Listar boletas (alias) | — Alias de compatibilidad | ⛔ |
| 342 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/boletas/{{id_boleta}}/xml` | GET | Descargar XML de boleta (alias) | — Alias de compatibilidad | ⛔ |
| 343 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/boletas/{{id_boleta}}/pdf` | GET | Descargar PDF de boleta (alias) | — Alias de compatibilidad | ⛔ |
| 344 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/boletas/{{id_anular}}/anular` | POST | Anular boleta (alias) | — Alias de compatibilidad | ⛔ |
| 345 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/configuracion` | GET | Obtener configuración (alias) | — Alias de compatibilidad | ⛔ |
| 346 | 25. Alias /sunat (compatibilidad) | `{{base_api}}/sunat/configuracion` | POST | Actualizar configuración (alias) | — Alias de compatibilidad | ⛔ |
| 347 | 26. Internas / diagnóstico (no para clientes) | `{{base_api}}/health` | GET | Health (estado de la API) | Monitoreo › Salud de la API | ✅ |
| 348 | 26. Internas / diagnóstico (no para clientes) | `{{base_api}}/debug/lookup` | GET | Debug — lookup (diagnóstico) | — Interno del proveedor | ⛔ |
| 349 | 26. Internas / diagnóstico (no para clientes) | `{{base_api}}/bridge/auth` | POST | Bridge — auth (INTERNO) | — Interno del proveedor | ⛔ |
| 350 | 26. Internas / diagnóstico (no para clientes) | `{{base_api}}/bridge/provision` | POST | Bridge — provision (INTERNO) | — Interno del proveedor | ⛔ |
| 351 | 26. Internas / diagnóstico (no para clientes) | `{{base_api}}/bridge/tenant` | DELETE | Bridge — delete tenant (INTERNO, DESTRUCTIVO) | — Interno del proveedor | ⛔ |

## Conteo por carpeta

| Carpeta | Solicitudes |
|---|---|
| 01. Configuración inicial | 12 |
| - Sucursales (CRUD) | 6 |
| - Series (CRUD) | 6 |
| - Clientes (CRUD) | 8 |
| 02. Régimen tributario | 6 |
| 03. Suscripción y planes | 7 |
| 04. Facturas (Tipo 01) | 39 |
| 05. Boletas (Tipo 03) | 22 |
| 06. Notas de Crédito (Tipo 07) | 15 |
| 07. Notas de Débito (Tipo 08) | 13 |
| 08. Resumen Diario (RC) | 10 |
| 09. Comunicación de Baja (RA / RR) | 11 |
| 10. Guía Remisión Remitente (Tipo 09) | 14 |
| 11. Guía Remisión Transportista (Tipo 31) | 14 |
| 12. Envío Manual a SUNAT | 9 |
| 13. Actualizar documentos | 6 |
| 14. Consultar CPE / CDR | 7 |
| 15. Panel de Control | 11 |
| 16. Reportes | 9 |
| 17. SIRE (Registro de Compras) | 38 |
| 18. Retenciones (Tipo 20) | 13 |
| 19. Percepciones (Tipo 40) | 16 |
| 20. Reversión (RR) | 4 |
| 21. Cotizaciones (interno) | 7 |
| 22. Notas de Venta (interno) | 8 |
| 23. Catálogos: productos y ubigeo | 10 |
| 24. Liquidaciones de Compra (Tipo 04) | 13 |
| 25. Alias /sunat (compatibilidad) | 12 |
| 26. Internas / diagnóstico (no para clientes) | 5 |
| **Total** | **351** |

## Conteo por método

| Método | Solicitudes |
|---|---|
| POST | 151 |
| GET | 165 |
| PUT | 25 |
| DELETE | 10 |

## Conteo por decisión de uso

| Decisión | Solicitudes |
|---|---|
| ✅ adoptar | 210 |
| ⛔ no usar | 31 |
| ⚙️ opcional | 27 |
| ⏳ diferir/fuera de alcance | 83 |

**Verificación:** 351 solicitudes inventariadas = 351 solicitudes en la colección (recorrido recursivo de `item`). Ninguna sin clasificar: sí.
