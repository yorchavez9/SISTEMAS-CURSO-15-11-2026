# 02 · Análisis individual de endpoints

> Documento generado a partir de `API FACTURACION SUNAT PERU ✅✅✅✅✅.postman_collection.json`: 351 solicitudes agrupadas en 228 rutas únicas (método + ruta). Cada solicitud conserva su número `#N`, el mismo que tiene en [01-inventario-endpoints.md](01-inventario-endpoints.md). Las solicitudes que comparten ruta se analizan juntas: una ficha común (puntos 1–22 del encargo) y, a continuación, cada solicitud con su descripción, query y body reales.

## Convenciones comunes a todos los endpoints

| Aspecto | Valor | Fuente |
|---|---|---|
| URL base | `{{base_url}}` = `https://sunat.kodevo.es/api/v1` (producción) o `http://api-pro.test/api/v1` (local). `{{base_api}}` = `https://sunat.kodevo.es/api` | Variables y descripción de la colección |
| Autenticación | Cabeceras `X-Api-Key` + `X-Api-Secret` de cada empresa (tenant). No hay `auth` de Postman configurado en la colección, en las carpetas ni en las solicitudes | Colección |
| Endpoints públicos (sin credenciales) | `POST /registro`, `GET /planes`, `POST /credenciales/recuperar`, `POST /credenciales/recuperar/verificar`, `GET /health` | Descripciones |
| Formato de respuesta | `{ "estado": "exito" o "error", "mensaje": "...", "datos": {...} o [...], "meta": {...} (paginación, opcional), "errores": {...} (validación) }` | Descripción de la colección y verificado en vivo (`GET /planes` devuelve `estado:"exito"`) |
| Error 401 sin cabeceras | `{"estado":"error","mensaje":"Las cabeceras X-Api-Key y X-Api-Secret son requeridas."}` | **Verificado en vivo** (13/11/2026) |
| Error 401 con credenciales inválidas | `{"estado":"error","mensaje":"Credenciales de API inválidas."}` | **Verificado en vivo** |
| `GET /api/health` | `{"estado":"ok","timestamp":...,"checks":[{componente,estado,detalle}]}` con BD, Redis, Disco, Almacenamiento, SUNAT beta y SUNAT producción | **Verificado en vivo** |
| `GET /api/v1/planes` | `datos[]` con `slug`, `nombre`, `precio_mensual`, `precio_anual`, `limites{documents_month, internal_documents_month, sucursales, productos, …}` y `caracteristicas[]`. Planes: `free` (30 docs/mes, 1 sucursal), `pro` (600 docs/mes, 3 sucursales), `business` (ilimitado, 10 sucursales). `-1` = ilimitado | **Verificado en vivo** |
| Ejemplos de respuesta en Postman | **Ninguno**: las 351 solicitudes tienen `response: []` | Colección |
| Scripts / tests de Postman | Ninguno (no hay `event` en la colección, las carpetas ni las solicitudes) | Colección |
| Paginación | Parámetro `por_pagina` en la mayoría; `per_page` en retenciones y percepciones (inconsistencia) | Colección |
| Estados SUNAT de un documento | `pendiente`, `enviado`, `aceptado`, `rechazado` | Carpeta 12 y #225 |
| Envío automático | Por defecto la API envía a SUNAT al crear el documento; con `enviar_automatico:false` queda `pendiente` | Carpetas 4 a 12 |
| Precios | `precio_unitario` **incluye IGV** (p. ej. 2360.00 = 2000 + 18 %); `mto_valor_unitario` es el valor sin impuestos (gratuitas, ICBPER) | Ejemplos #46, #52, #58 |

**Códigos HTTP.** La colección no documenta ningún código HTTP. Solo están verificados `200` (éxito en GET público) y `401` (sin credenciales o credenciales inválidas). Por el campo `errores` del envelope y las descripciones, también cabe esperar `422` (validación), `404` (recurso inexistente), `409`/`422` (operación no permitida por el estado, p. ej. editar un documento aceptado) y `402`/`429` (cupo del plan agotado). **Ninguno de estos está verificado**: hay que confirmarlos en la Fase 1 con credenciales beta (ver los pendientes en 03).

**Cómo leer «Obligatorio (inferido)».** La colección no trae esquema. Un campo se marca *Sí* cuando aparece en **todos** los ejemplos de esa ruta, y *No (k/n)* cuando aparece solo en k de los n ejemplos. Hay que confirmarlo con la documentación del proveedor (`documentacion/*.md`), que la colección referencia pero que **no se entregó**.


---

## `POST /v1/registro`

- **Carpeta(s) Postman:** 01. Configuración inicial
- **Solicitudes:** #1
- **Módulo del sistema:** Configuración › Alta de empresa en la API (asistente opcional)
- **Decisión de uso:** ADOPTAR (opcional, onboarding)
- **Autenticación:** pública (sin credenciales)
- **Parámetros de ruta:** ninguno
- **Dependencias:** GET /planes (elegir plan). Requiere certificado .pfx, usuario/clave SOL y (para GRE) client_id/client_secret.
- **Datos a guardar en MySQL:** companies (snapshot), api_integrations (api_key, api_secret cifrado, entorno), certificates (solo metadatos), api_connection_logs

**Body multipart/form-data (#1):**

| Campo | Tipo | Valor de ejemplo |
|---|---|---|
| `ruc` | text | 20161515648 |
| `razon_social` | text | EMPRESA EJEMPLOS SAC |
| `direccion` | text | AV. PRINCIPAL 123 |
| `ubigeo` | text | 150101 |
| `sol_user` | text | MODDATOS |
| `sol_pass` | text | (secreto, no se reproduce) |
| `certificado` | file | (archivo) |
| `contrasena_certificado` | text | (secreto, no se reproduce) |
| `tax_regime` | text | general |
| `departamento` | text | LIMA |
| `provincia` | text | LIMA |
| `distrito` | text | MIRAFLORES |
| `plan` | text | pro |
| `entorno` | text | beta |
| `client_id` | text | test-85e5b0ae-255c-4891-a595-0b98c65c9854 |
| `client_secret` | text | (secreto, no se reproduce) |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#1 · Registrar empresa (cert PFX)**: `POST {{base_url}}/registro`
  - Descripción / regla de negocio: POST público. Devuelve api_key + api_secret. Guárdalos: el secret NO se puede recuperar.
  - Headers: `Accept`, `X-Api-Key` (desactivada), `X-Api-Secret` (desactivada)

---

## `GET /v1/planes`

- **Carpeta(s) Postman:** 01. Configuración inicial
- **Solicitudes:** #2
- **Módulo del sistema:** Configuración › Suscripción
- **Decisión de uso:** ADOPTAR
- **Autenticación:** pública (sin credenciales)
- **Parámetros de ruta:** ninguno
- **Dependencias:** Ninguna (público).
- **Datos a guardar en MySQL:** Sin persistencia (caché 24 h)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#2 · Listar planes (público)**: `GET {{base_url}}/planes`
  - Descripción / regla de negocio: Lista los planes de suscripción disponibles (free, basic, premium, business...).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/empresa`

- **Carpeta(s) Postman:** 01. Configuración inicial; 02. Régimen tributario
- **Solicitudes:** #3, #4, #38
- **Módulo del sistema:** Configuración › Integración API (validación) y Datos de empresa
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales X-Api-Key/X-Api-Secret.
- **Datos a guardar en MySQL:** api_integrations (status, last_validated_at); companies (ruc, razón social, dirección, ubigeo); company_settings (tax_regime, tasa_igv_vigente, entorno); api_sync_logs

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#3 · GET Empresa (perfil)**: `GET {{base_url}}/empresa`
  - Descripción / regla de negocio: Datos completos de tu empresa: régimen, plan, contadores de uso, certificado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#4 · GET Empresa (perfil) Copy**: `GET {{base_url}}/empresa`
  - Descripción / regla de negocio: Datos completos de tu empresa: régimen, plan, contadores de uso, certificado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#38 · Ver régimen y tasa vigente**: `GET {{base_url}}/empresa`
  - Descripción / regla de negocio: Revisa "tax_regime" y "tasa_igv_vigente" en la respuesta.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `PUT /v1/empresa`

- **Carpeta(s) Postman:** 01. Configuración inicial; 02. Régimen tributario
- **Solicitudes:** #5, #33, #34, #35, #36, #37
- **Módulo del sistema:** Configuración › Datos de empresa / Régimen tributario
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** GET /empresa previo (para calcular diferencias).
- **Datos a guardar en MySQL:** companies, company_settings, api_sync_logs, audit_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `ruc` | string | No (1/6) | p. ej. `20161515648` |
| `razon_social` | string | No (1/6) | p. ej. `MI EMPRESA SAC` |
| `nombre_comercial` | string | No (1/6) | p. ej. `MI EMPRESA` |
| `direccion` | string | No (1/6) | p. ej. `AV. PRINCIPAL 456` |
| `ubigeo` | string | No (1/6) | p. ej. `150101` |
| `departamento` | string | No (1/6) | p. ej. `LIMA` |
| `provincia` | string | No (1/6) | p. ej. `LIMA` |
| `distrito` | string | No (1/6) | p. ej. `LIMA` |
| `telefonos` | array | No (1/6) |  |
| `emails` | array | No (1/6) |  |
| `mensaje_agradecimiento` | string | No (1/6) | p. ej. `Gracias por su compra` |
| `webhook_url` | string | No (1/6) | p. ej. `https://miempresa.pe/sunat-webhook` |
| `entorno` | string | No (1/6) | `beta` |
| `client_id` | string | No (1/6) | p. ej. `test-85e5b0ae-255c-4891-a595-0b98c65c9854` |
| `client_secret` | string | No (1/6) | (secreto) |
| `tax_regime` | string | No (4/6) | `general`, `mype`, `rus` |
| `nrus_categoria` | string | No (2/6) | `1`, `2` |
| `igv_rate_override` | integer | No (1/6) | p. ej. `18` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#5 · PUT Empresa (actualizar datos)**: `PUT {{base_url}}/empresa`
  - Descripción / regla de negocio: Actualiza datos comerciales y de contacto. NO usar para cambiar régimen tributario.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "ruc": "20161515648",
    "razon_social": "MI EMPRESA SAC",
    "nombre_comercial": "MI EMPRESA",
    "direccion": "AV. PRINCIPAL 456",
    "ubigeo": "150101",
    "departamento": "LIMA",
    "provincia": "LIMA",
    "distrito": "LIMA",
    "telefonos": [
        "+51 999 888 777"
    ],
    "emails": [
        "contacto@miempresa.pe"
    ],
    "mensaje_agradecimiento": "Gracias por su compra",
    "webhook_url": "https://miempresa.pe/sunat-webhook",
    "entorno": "beta", // production
    "client_id": "test-85e5b0ae-255c-4891-a595-0b98c65c9854",
    "client_secret": "test-Hty/M6QshYvPgItX2P0+Kw=="
}
```

- **#33 · Cambiar a régimen GENERAL (IGV 18%)**: `PUT {{base_url}}/empresa`
  - Descripción / regla de negocio: Régimen estándar — todas las operaciones gravadas con 18% IGV.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "tax_regime": "general"
}
```

- **#34 · Cambiar a Régimen MYPE Tributario**: `PUT {{base_url}}/empresa`
  - Descripción / regla de negocio: Régimen MYPE Tributario. IGV normal 18%. Valores válidos de tax_regime: general, rer, mype, rus. La tasa reducida de restaurantes/hoteles (Ley 31556) ya NO es un régimen: configúrala con igv_rate_override (ver ejemplo Override manual).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "tax_regime": "mype"
}
```

- **#35 · Cambiar a Nuevo RUS (rus) Categoría 1 (S/ 20)**: `PUT {{base_url}}/empresa`
  - Descripción / regla de negocio: NRUS = Nuevo RUS. Solo emite boletas (NO facturas, NO notas). IGV=0. tipo_operacion auto = 0113.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "tax_regime": "rus",
    "nrus_categoria": "1"
}
```

- **#36 · Cambiar a Nuevo RUS (rus) Categoría 2 (S/ 50)**: `PUT {{base_url}}/empresa`
  - Descripción / regla de negocio: Cambia el régimen tributario de la empresa a Nuevo RUS, categoría 2.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "tax_regime": "rus",
    "nrus_categoria": "2"
}
```

- **#37 · Override manual de tasa IGV (avanzado)**: `PUT {{base_url}}/empresa`
  - Descripción / regla de negocio: Solo usar para casos especiales. Ignora el régimen y fuerza la tasa.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "igv_rate_override": 18
}
```


---

## `POST /v1/empresa/logo`

- **Carpeta(s) Postman:** 01. Configuración inicial
- **Solicitudes:** #6
- **Módulo del sistema:** Configuración › Datos de empresa
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** companies.logo_path (copia local para la UI), api_sync_logs

**Body multipart/form-data (#6):**

| Campo | Tipo | Valor de ejemplo |
|---|---|---|
| `logo` | file | (archivo) |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#6 · Subir logo de empresa**: `POST {{base_url}}/empresa/logo`
  - Descripción / regla de negocio: Sube logo PNG/JPG. Aparecerá en los PDFs de comprobantes.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/empresa/certificado`

- **Carpeta(s) Postman:** 01. Configuración inicial
- **Solicitudes:** #7
- **Módulo del sistema:** Configuración › Certificados digitales
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** certificates (metadatos: nombre de archivo, fecha de carga, usuario; NUNCA el .pfx ni su contraseña)

**Body multipart/form-data (#7):**

| Campo | Tipo | Valor de ejemplo |
|---|---|---|
| `certificado` | file | (archivo) |
| `contrasena_certificado` | text | (secreto, no se reproduce) |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#7 · Subir / actualizar certificado SUNAT**: `POST {{base_url}}/empresa/certificado`
  - Descripción / regla de negocio: Reemplaza el certificado .pfx. Útil al renovar el cert anual.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/empresa/credenciales`

- **Carpeta(s) Postman:** 01. Configuración inicial
- **Solicitudes:** #8
- **Módulo del sistema:** Configuración › Integración API
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** api_integrations (verificación de api_key enmascarada)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#8 · API key actual**: `GET {{base_url}}/empresa/credenciales`
  - Descripción / regla de negocio: Consulta local + SUNAT/RENIEC. Si existe en BD lo devuelve; si no, llama a SUNAT/RENIEC y lo guarda. Params: tipo (1=DNI, 4=CE, 6=RUC, 7=Pasaporte) + numero.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/empresa/credenciales/regenerar`

- **Carpeta(s) Postman:** 01. Configuración inicial
- **Solicitudes:** #9
- **Módulo del sistema:** Configuración › Integración API (rotación)
- **Decisión de uso:** ADOPTAR (con confirmación)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas; sin envíos en curso (bloqueo de integración).
- **Datos a guardar en MySQL:** api_integrations (nuevo par, credential_version+1), api_connection_logs, audit_logs

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#9 · Genera uno nuevo api key y api secret**: `POST {{base_url}}/empresa/credenciales/regenerar`
  - Descripción / regla de negocio: Consulta local + SUNAT/RENIEC. Si existe en BD lo devuelve; si no, llama a SUNAT/RENIEC y lo guarda. Params: tipo (1=DNI, 4=CE, 6=RUC, 7=Pasaporte) + numero.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Body: `(vacío)`

---

## `DELETE /v1/empresa`

- **Carpeta(s) Postman:** 01. Configuración inicial
- **Solicitudes:** #10
- **Módulo del sistema:** — (NO exponer en el sistema)
- **Decisión de uso:** NO USAR: destructivo e irreversible
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#10 · Eliminar empresa**: `DELETE {{base_url}}/empresa`
  - Descripción / regla de negocio: Elimina la empresa (tenant) autenticada. Irreversible.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/credenciales/recuperar`

- **Carpeta(s) Postman:** 01. Configuración inicial
- **Solicitudes:** #11
- **Módulo del sistema:** Configuración › Integración API (recuperación)
- **Decisión de uso:** ADOPTAR (asistente)
- **Autenticación:** pública (sin credenciales)
- **Parámetros de ruta:** ninguno
- **Dependencias:** Ninguna (público).
- **Datos a guardar en MySQL:** api_connection_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `ruc` | string | Sí | p. ej. `{{ruc_empresa}}` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#11 · Recuperar credenciales (solicitar)**: `POST {{base_url}}/credenciales/recuperar`
  - Descripción / regla de negocio: PÚBLICO (sin api key). Envía por correo un token de 64 caracteres. Acepta 'ruc' o 'email'.
  - Headers: `Accept`, `Content-Type`
  - Ejemplo de solicitud:

```json
{
    "ruc": "{{ruc_empresa}}"
}
```


---

## `POST /v1/credenciales/recuperar/verificar`

- **Carpeta(s) Postman:** 01. Configuración inicial
- **Solicitudes:** #12
- **Módulo del sistema:** Configuración › Integración API (recuperación)
- **Decisión de uso:** ADOPTAR (asistente)
- **Autenticación:** pública (sin credenciales)
- **Parámetros de ruta:** ninguno
- **Dependencias:** POST /credenciales/recuperar (token de 64 caracteres por correo).
- **Datos a guardar en MySQL:** api_integrations (nuevo par cifrado), audit_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `token` | string | Sí | p. ej. `PEGAR_TOKEN_DE_64_CARACTERES_RECIBIDO_POR_CORREO_AQUI_000000000000` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#12 · Recuperar credenciales (verificar token)**: `POST {{base_url}}/credenciales/recuperar/verificar`
  - Descripción / regla de negocio: PÚBLICO. Con el token del correo devuelve el nuevo api_key/api_secret.
  - Headers: `Accept`, `Content-Type`
  - Ejemplo de solicitud:

```json
{
    "token": "PEGAR_TOKEN_DE_64_CARACTERES_RECIBIDO_POR_CORREO_AQUI_000000000000"
}
```


---

## `POST /v1/sucursales`

- **Carpeta(s) Postman:** - Sucursales (CRUD)
- **Solicitudes:** #13, #14
- **Módulo del sistema:** Configuración › Sucursales y establecimientos
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas; GET /catalogos/ubigeo/* para el ubigeo.
- **Datos a guardar en MySQL:** establishments (api_id, cod_local, nombre, dirección, ubigeo, es_principal), api_sync_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `nombre` | string | Sí | p. ej. `Sucursal Principal` |
| `cod_local` | string | Sí | p. ej. `0002` |
| `direccion` | string | Sí | p. ej. `AV. PRINCIPAL 123, LIMA` |
| `ubigeo` | string | Sí | p. ej. `150101` |
| `es_principal` | boolean | Sí | `True`, `False` |
| `telefono` | string | No (1/2) | p. ej. `+51 999 888 777` |
| `email` | string | No (1/2) | p. ej. `principal@miempresa.pe` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#13 · Crear sucursal**: `POST {{base_url}}/sucursales`
  - Descripción / regla de negocio: cod_local debe ser único. SUNAT requiere "0000" para el establecimiento principal.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "nombre": "Sucursal Principal",
    "cod_local": "0002",
    "direccion": "AV. PRINCIPAL 123, LIMA",
    "ubigeo": "150101",
    "es_principal": true,
    "telefono": "+51 999 888 777",
    "email": "principal@miempresa.pe"
}
```

- **#14 · Crear sucursal secundaria**: `POST {{base_url}}/sucursales`
  - Descripción / regla de negocio: Crea una sucursal/establecimiento anexo adicional (cod_local distinto del principal).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "nombre": "Sucursal Norte",
    "cod_local": "0001",
    "direccion": "AV. ARGENTINA 1234, LIMA",
    "ubigeo": "150101",
    "es_principal": false
}
```


---

## `GET /v1/sucursales`

- **Carpeta(s) Postman:** - Sucursales (CRUD)
- **Solicitudes:** #15
- **Módulo del sistema:** Configuración › Sucursales y establecimientos
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas; GET /catalogos/ubigeo/* para el ubigeo.
- **Datos a guardar en MySQL:** establishments (api_id, cod_local, nombre, dirección, ubigeo, es_principal), api_sync_logs

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#15 · Listar sucursales**: `GET {{base_url}}/sucursales`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sucursales/{id}`

- **Carpeta(s) Postman:** - Sucursales (CRUD)
- **Solicitudes:** #16
- **Módulo del sistema:** Configuración › Sucursales y establecimientos
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas; GET /catalogos/ubigeo/* para el ubigeo.
- **Datos a guardar en MySQL:** establishments (api_id, cod_local, nombre, dirección, ubigeo, es_principal), api_sync_logs

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#16 · Ver sucursal {id}**: `GET {{base_url}}/sucursales/1`
  - Descripción / regla de negocio: Devuelve el detalle del registro.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `PUT /v1/sucursales/{id}`

- **Carpeta(s) Postman:** - Sucursales (CRUD)
- **Solicitudes:** #17
- **Módulo del sistema:** Configuración › Sucursales y establecimientos
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas; GET /catalogos/ubigeo/* para el ubigeo.
- **Datos a guardar en MySQL:** establishments (api_id, cod_local, nombre, dirección, ubigeo, es_principal), api_sync_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `nombre` | string | Sí | p. ej. `Sucursal Principal Lima Centro` |
| `telefono` | string | Sí | p. ej. `+51 999 111 222` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#17 · Actualizar sucursal**: `PUT {{base_url}}/sucursales/1`
  - Descripción / regla de negocio: Corrige los datos del comprobante (solo si no fue aceptado) para reenviarlo.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "nombre": "Sucursal Principal Lima Centro",
    "telefono": "+51 999 111 222"
}
```


---

## `DELETE /v1/sucursales/{id}`

- **Carpeta(s) Postman:** - Sucursales (CRUD)
- **Solicitudes:** #18
- **Módulo del sistema:** Configuración › Sucursales y establecimientos
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas; GET /catalogos/ubigeo/* para el ubigeo.
- **Datos a guardar en MySQL:** establishments (api_id, cod_local, nombre, dirección, ubigeo, es_principal), api_sync_logs

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#18 · Eliminar sucursal**: `DELETE {{base_url}}/sucursales/2`
  - Descripción / regla de negocio: Elimina una sucursal (si no tiene comprobantes asociados).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/series`

- **Carpeta(s) Postman:** - Series (CRUD)
- **Solicitudes:** #19
- **Módulo del sistema:** Configuración › Series de comprobantes
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Sucursal existente en la API (sucursal_id).
- **Datos a guardar en MySQL:** document_series (api_id, tipo, serie, establishment_id, correlativo, is_active), api_sync_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `series` | array | Sí |  |
| `series[].tipo` | string | Sí | `factura`, `boleta`, `nota_credito`, `nota_debito`, `guia_remision`, `guia_transportista`, `retencion`, `percepcion` |
| `series[].serie` | string | Sí | `F001`, `B001`, `FC01`, `FD01`, `T001`, `V001`, `R001`, `P001` |
| `series[].sucursal_id` | integer | Sí | p. ej. `1` |
| `series[].correlativo_inicial` | integer | Sí | p. ej. `0` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#19 · Crear series (todos los tipos)**: `POST {{base_url}}/series`
  - Descripción / regla de negocio: Crea múltiples series en una sola request. Prefijos: F (factura), B (boleta), FC/FD (notas), T/V (guías), R/P (retención/percepción).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
  "series": [
    {
      "tipo": "factura",
      "serie": "F001",
      "sucursal_id": 1,
      "correlativo_inicial": 0
    },
    {
      "tipo": "boleta",
      "serie": "B001",
      "sucursal_id": 1,
      "correlativo_inicial": 0
    },
    {
      "tipo": "nota_credito",
      "serie": "FC01",
      "sucursal_id": 1
    },
    {
      "tipo": "nota_debito",
      "serie": "FD01",
      "sucursal_id": 1
    },
    {
      "tipo": "guia_remision",
      "serie": "T001",
      "sucursal_id": 1
    },
    {
      "tipo": "guia_transportista",
      "serie": "V001",
      "sucursal_id": 1
    },
    {
      "tipo": "retencion",
      "serie": "R001",
      "sucursal_id": 1
    },
    {
      "tipo": "percepcion",
      "serie": "P001",
      "sucursal_id": 1
    }
  ]
}
```


---

## `GET /v1/series`

- **Carpeta(s) Postman:** - Series (CRUD)
- **Solicitudes:** #20
- **Módulo del sistema:** Configuración › Series de comprobantes
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Sucursal existente en la API (sucursal_id).
- **Datos a guardar en MySQL:** document_series (api_id, tipo, serie, establishment_id, correlativo, is_active), api_sync_logs

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#20 · Listar series**: `GET {{base_url}}/series`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/series/{id}`

- **Carpeta(s) Postman:** - Series (CRUD)
- **Solicitudes:** #21
- **Módulo del sistema:** Configuración › Series de comprobantes
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Sucursal existente en la API (sucursal_id).
- **Datos a guardar en MySQL:** document_series (api_id, tipo, serie, establishment_id, correlativo, is_active), api_sync_logs

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#21 · Ver serie {id}**: `GET {{base_url}}/series/1`
  - Descripción / regla de negocio: Devuelve el detalle del registro.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `PUT /v1/series/{id}`

- **Carpeta(s) Postman:** - Series (CRUD)
- **Solicitudes:** #22
- **Módulo del sistema:** Configuración › Series de comprobantes
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Sucursal existente en la API (sucursal_id).
- **Datos a guardar en MySQL:** document_series (api_id, tipo, serie, establishment_id, correlativo, is_active), api_sync_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `is_active` | boolean | Sí | `False` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#22 · Activar/desactivar serie**: `PUT {{base_url}}/series/1`
  - Descripción / regla de negocio: Útil para "retirar" una serie sin borrarla. Las series no se eliminan, solo se desactivan.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "is_active": false
}
```


---

## `POST /v1/series/init-defaults`

- **Carpeta(s) Postman:** - Series (CRUD)
- **Solicitudes:** #23
- **Módulo del sistema:** Configuración › Series de comprobantes
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Sucursal existente en la API (sucursal_id).
- **Datos a guardar en MySQL:** document_series (api_id, tipo, serie, establishment_id, correlativo, is_active), api_sync_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie_factura` | string | Sí | p. ej. `F001` |
| `correlativo_factura` | integer | Sí | p. ej. `0` |
| `serie_boleta` | string | Sí | p. ej. `B001` |
| `correlativo_boleta` | integer | Sí | p. ej. `0` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#23 · Crear series por defecto (F001/B001)**: `POST {{base_url}}/series/init-defaults`
  - Descripción / regla de negocio: Crea las series por defecto de factura y boleta. Todos los campos son opcionales.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie_factura": "F001",
    "correlativo_factura": 0,
    "serie_boleta": "B001",
    "correlativo_boleta": 0
}
```


---

## `DELETE /v1/series/{id}`

- **Carpeta(s) Postman:** - Series (CRUD)
- **Solicitudes:** #24
- **Módulo del sistema:** Configuración › Series de comprobantes
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Sucursal existente en la API (sucursal_id).
- **Datos a guardar en MySQL:** document_series (api_id, tipo, serie, establishment_id, correlativo, is_active), api_sync_logs

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#24 · Eliminar serie**: `DELETE {{base_url}}/series/1`
  - Descripción / regla de negocio: Elimina una serie por su id.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/clientes`

- **Carpeta(s) Postman:** - Clientes (CRUD)
- **Solicitudes:** #25, #26
- **Módulo del sistema:** Clientes (directorio en la API)
- **Decisión de uso:** OPCIONAL: la emisión envía el cliente embebido; el maestro de clientes vive en MySQL
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** customers.api_customer_id (solo si se habilita la sincronización)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `tipo_documento` | string | Sí | `6`, `1` |
| `numero_documento` | string | Sí | p. ej. `20512345678` |
| `razon_social` | string | Sí | p. ej. `EMPRESA DEMO SAC` |
| `nombre_comercial` | string | No (1/2) | p. ej. `DEMO` |
| `direccion` | string | Sí | p. ej. `AV. AREQUIPA 1234, LIMA` |
| `email` | string | Sí | p. ej. `contacto@demo.pe` |
| `telefono` | string | No (1/2) | p. ej. `+51 999 111 222` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#25 · Crear cliente (RUC)**: `POST {{base_url}}/clientes`
  - Descripción / regla de negocio: Cat. 06 tipo_documento: 0=Otros, 1=DNI, 4=Carnet ext., 6=RUC, 7=Pasaporte, A=Cédula diplomática.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "tipo_documento": "6",
    "numero_documento": "20512345678",
    "razon_social": "EMPRESA DEMO SAC",
    "nombre_comercial": "DEMO",
    "direccion": "AV. AREQUIPA 1234, LIMA",
    "email": "contacto@demo.pe",
    "telefono": "+51 999 111 222"
}
```

- **#26 · Crear cliente persona natural (DNI)**: `POST {{base_url}}/clientes`
  - Descripción / regla de negocio: Da de alta un cliente persona natural identificado por DNI.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "tipo_documento": "1",
    "numero_documento": "12345678",
    "razon_social": "JUAN PEREZ LOPEZ",
    "direccion": "JR. AYACUCHO 456, LIMA",
    "email": "juan@gmail.com"
}
```


---

## `GET /v1/clientes`

- **Carpeta(s) Postman:** - Clientes (CRUD)
- **Solicitudes:** #27, #28
- **Módulo del sistema:** Clientes (directorio en la API)
- **Decisión de uso:** OPCIONAL: la emisión envía el cliente embebido; el maestro de clientes vive en MySQL
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** customers.api_customer_id (solo si se habilita la sincronización)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#27 · Listar clientes**: `GET {{base_url}}/clientes`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#28 · Buscar cliente por nombre/documento**: `GET {{base_url}}/clientes?buscar=demo`
  - Descripción / regla de negocio: Busca clientes por coincidencia de nombre o número de documento.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `buscar=demo`

---

## `GET /v1/clientes/{id}`

- **Carpeta(s) Postman:** - Clientes (CRUD)
- **Solicitudes:** #29
- **Módulo del sistema:** Clientes (directorio en la API)
- **Decisión de uso:** OPCIONAL: la emisión envía el cliente embebido; el maestro de clientes vive en MySQL
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** customers.api_customer_id (solo si se habilita la sincronización)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#29 · Ver cliente por id**: `GET {{base_url}}/clientes/1`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `PUT /v1/clientes/{id}`

- **Carpeta(s) Postman:** - Clientes (CRUD)
- **Solicitudes:** #30
- **Módulo del sistema:** Clientes (directorio en la API)
- **Decisión de uso:** OPCIONAL: la emisión envía el cliente embebido; el maestro de clientes vive en MySQL
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** customers.api_customer_id (solo si se habilita la sincronización)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `razon_social` | string | Sí | p. ej. `EMPRESA DEMO SAC ACTUALIZADA` |
| `email` | string | Sí | p. ej. `nuevo@demo.pe` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#30 · Actualizar cliente**: `PUT {{base_url}}/clientes/1`
  - Descripción / regla de negocio: Corrige los datos del comprobante (solo si no fue aceptado) para reenviarlo.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "razon_social": "EMPRESA DEMO SAC ACTUALIZADA",
    "email": "nuevo@demo.pe"
}
```


---

## `DELETE /v1/clientes/{id}`

- **Carpeta(s) Postman:** - Clientes (CRUD)
- **Solicitudes:** #31
- **Módulo del sistema:** Clientes (directorio en la API)
- **Decisión de uso:** OPCIONAL: la emisión envía el cliente embebido; el maestro de clientes vive en MySQL
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** customers.api_customer_id (solo si se habilita la sincronización)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#31 · Eliminar cliente**: `DELETE {{base_url}}/clientes/1`
  - Descripción / regla de negocio: Elimina un cliente del directorio de la empresa.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/buscar-documento`

- **Carpeta(s) Postman:** - Clientes (CRUD)
- **Solicitudes:** #32
- **Módulo del sistema:** Clientes (consulta DNI/RUC) y Guías (destinatario/transportista)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** customers (tras confirmación del usuario), customer_lookups (caché/auditoría)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#32 · Buscar documento (RUC/DNI)**: `GET {{base_url}}/buscar-documento?tipo=6&numero=20601234567`
  - Descripción / regla de negocio: tipo: 1=DNI, 6=RUC, 4=Carné ext., 7=Pasaporte, 0=Otros. Devuelve datos del cliente (local o SUNAT).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/suscripcion`

- **Carpeta(s) Postman:** 03. Suscripción y planes
- **Solicitudes:** #39
- **Módulo del sistema:** Configuración › Suscripción y uso
- **Decisión de uso:** ADOPTAR (solo lectura de plan/uso); alta/cambio/cancelación de plan fuera del POS
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia obligatoria (caché en company_settings.plan_snapshot)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#39 · Ver suscripción actual**: `GET {{base_url}}/suscripcion`
  - Descripción / regla de negocio: Devuelve el detalle del registro.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/suscripcion`

- **Carpeta(s) Postman:** 03. Suscripción y planes
- **Solicitudes:** #40, #41
- **Módulo del sistema:** Configuración › Suscripción y uso
- **Decisión de uso:** ADOPTAR (solo lectura de plan/uso); alta/cambio/cancelación de plan fuera del POS
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia obligatoria (caché en company_settings.plan_snapshot)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `plan_slug` | string | Sí | `business`, `pro` |
| `ciclo_facturacion` | string | Sí | `monthly`, `yearly` |
| `prueba` | boolean | No (1/2) | `True` |
| `token` | string | No (1/2) | p. ej. `tok_xxx_del_gateway_de_pagos` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#40 · Crear / activar suscripción (con trial de 14 días)**: `POST {{base_url}}/suscripcion`
  - Descripción / regla de negocio: plan_slug: free | pro | business. ciclo_facturacion: monthly | yearly. prueba=true activa trial 14 días gratis.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "plan_slug": "business",
    "ciclo_facturacion": "monthly",
    "prueba": true
}
```

- **#41 · Crear suscripción pagada**: `POST {{base_url}}/suscripcion`
  - Descripción / regla de negocio: Crea una suscripción de pago para la empresa.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "plan_slug": "pro",
    "ciclo_facturacion": "yearly",
    "token": "tok_xxx_del_gateway_de_pagos"
}
```


---

## `PUT /v1/suscripcion/cambiar-plan`

- **Carpeta(s) Postman:** 03. Suscripción y planes
- **Solicitudes:** #42
- **Módulo del sistema:** Configuración › Suscripción y uso
- **Decisión de uso:** ADOPTAR (solo lectura de plan/uso); alta/cambio/cancelación de plan fuera del POS
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia obligatoria (caché en company_settings.plan_snapshot)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `plan_slug` | string | Sí | `business` |
| `ciclo_facturacion` | string | Sí | `monthly` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#42 · Cambiar de plan**: `PUT {{base_url}}/suscripcion/cambiar-plan`
  - Descripción / regla de negocio: Cambia el plan de la empresa (afecta el cupo mensual y las funciones).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "plan_slug": "business",
    "ciclo_facturacion": "monthly"
}
```


---

## `PUT /v1/suscripcion/cancelar`

- **Carpeta(s) Postman:** 03. Suscripción y planes
- **Solicitudes:** #43
- **Módulo del sistema:** Configuración › Suscripción y uso
- **Decisión de uso:** ADOPTAR (solo lectura de plan/uso); alta/cambio/cancelación de plan fuera del POS
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia obligatoria (caché en company_settings.plan_snapshot)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#43 · Cancelar suscripción**: `PUT {{base_url}}/suscripcion/cancelar`
  - Descripción / regla de negocio: Cancela la suscripción activa de la empresa.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Body: `[]`

---

## `GET /v1/suscripcion/pagos`

- **Carpeta(s) Postman:** 03. Suscripción y planes
- **Solicitudes:** #44
- **Módulo del sistema:** Configuración › Suscripción y uso
- **Decisión de uso:** ADOPTAR (solo lectura de plan/uso); alta/cambio/cancelación de plan fuera del POS
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia obligatoria (caché en company_settings.plan_snapshot)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#44 · Historial de pagos**: `GET {{base_url}}/suscripcion/pagos`
  - Descripción / regla de negocio: Lista el historial de pagos de la suscripción.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/suscripcion/uso`

- **Carpeta(s) Postman:** 03. Suscripción y planes
- **Solicitudes:** #45
- **Módulo del sistema:** Configuración › Suscripción y uso
- **Decisión de uso:** ADOPTAR (solo lectura de plan/uso); alta/cambio/cancelación de plan fuera del POS
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia obligatoria (caché en company_settings.plan_snapshot)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#45 · Uso del mes (límites del plan)**: `GET {{base_url}}/suscripcion/uso`
  - Descripción / regla de negocio: Contadores: documentos emitidos vs límite del plan.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/facturas`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01); 19. Percepciones (Tipo 40)
- **Solicitudes:** #46, #47, #48, #49, #50, #51, #52, #53, #54, #55, #56, #57, #58, #59, #60, #61, #62, #63, #64, #65, #277, #278, #279
- **Módulo del sistema:** Facturación electrónica › Emisión
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Empresa configurada + certificado + serie activa del tipo.
- **Datos a guardar en MySQL:** electronic_documents, electronic_document_items, electronic_document_installments (cuotas), document_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `F001` |
| `correlativo` | integer | No (1/23) | p. ej. `601` |
| `fecha_emision` | string | Sí | p. ej. `2026-08-23` |
| `tipo_operacion` | string | Sí | `0101`, `0200` |
| `tipo_moneda` | string | Sí | `PEN`, `USD` |
| `forma_pago` | string | No (6/23) | `Contado`, `Credito` |
| `cliente` | object | Sí |  |
| `cliente.tipo_doc` | string | Sí | `6`, `0` |
| `cliente.num_doc` | string | Sí | p. ej. `20601234567` |
| `cliente.razon_social` | string | Sí | p. ej. `DISTRIBUIDORA COMERCIAL DEL PACIFICO S.A.C.` |
| `cliente.direccion` | string | No (11/23) | p. ej. `AV. REPUBLICA DE PANAMA NRO. 3565, SURQUILLO - LIMA` |
| `items` | array | Sí |  |
| `items[].codigo` | string | Sí | p. ej. `PROD-001` |
| `items[].descripcion` | string | Sí | p. ej. `Laptop Lenovo ThinkPad E14` |
| `items[].unidad` | string | Sí | `NIU`, `ZZ`, `KGM`, `SA`, `GLL` |
| `items[].cantidad` | integer | Sí | p. ej. `1` |
| `items[].precio_unitario` | integer/number (decimal) | Sí | p. ej. `2360.0` |
| `items[].tip_afe_igv` | string | Sí | `10`, `20`, `40`, `30`, `11`, `17`, `13`, `32` |
| `items[].cod_producto_sunat` | string | No (1/23) | p. ej. `78181500` |
| `fecha_vencimiento` | string | No (1/23) | p. ej. `2026-10-04` |
| `cuotas` | array | No (1/23) |  |
| `cuotas[].monto` | integer | No (1/23) | p. ej. `590` |
| `cuotas[].fecha_pago` | string | No (1/23) | p. ej. `2026-09-04` |
| `items[].mto_valor_unitario` | integer/number (decimal) | No (4/23) | p. ej. `100` |
| `items[].porcentaje_igv` | integer | No (3/23) | `18`, `4` |
| `detraccion` | object | No (1/23) |  |
| `detraccion.tipo_operacion` | string | No (1/23) | `1001` |
| `detraccion.cod_bien` | string | No (1/23) | `014` |
| `detraccion.cod_medio_pago` | string | No (1/23) | `001` |
| `detraccion.cta_banco` | string | No (1/23) | p. ej. `0004-3342343243` |
| `detraccion.porcentaje` | number (decimal) | No (1/23) | `4.0` |
| `detraccion.monto` | number (decimal) | No (1/23) | p. ej. `37.76` |
| `anticipos` | array | No (1/23) |  |
| `anticipos[].tipo_doc` | string | No (1/23) | `02` |
| `anticipos[].serie` | string | No (1/23) | `F001` |
| `anticipos[].correlativo` | string | No (1/23) | p. ej. `111` |
| `anticipos[].monto` | integer | No (1/23) | p. ej. `100` |
| `descuentos_globales` | array | No (2/23) |  |
| `descuentos_globales[].cod_tipo` | string | No (2/23) | `02`, `03` |
| `descuentos_globales[].monto` | integer/number (decimal) | No (2/23) | p. ej. `3.0` |
| `items[].descuentos` | array | No (1/23) |  |
| `items[].descuentos[].cod_tipo` | string | No (1/23) | `00` |
| `items[].descuentos[].monto` | integer | No (1/23) | p. ej. `4` |
| `descuentos_globales[].monto_base` | integer | No (1/23) | p. ej. `100` |
| `descuentos_globales[].factor` | number (decimal) | No (1/23) | p. ej. `0.1` |
| `items[].factor_icbper` | number (decimal) | No (2/23) | `0.2` |
| `items[].porcentaje_isc` | integer | No (1/23) | p. ej. `17` |
| `items[].tip_sis_isc` | string | No (1/23) | `01` |
| `tipo_documento` | string | No (3/23) | `01` |
| `guias` | array | No (1/23) |  |
| `guias[].tipo_doc` | string | No (1/23) | `09` |
| `guias[].nro_doc` | string | No (1/23) | p. ej. `T001-2` |
| `enviar_automatico` | boolean | No (2/23) | `False` |
| `percepcion` | object | No (3/23) |  |
| `percepcion.cod_regimen` | string | No (3/23) | `03`, `02`, `01` |
| `percepcion.porcentaje` | integer/number (decimal) | No (3/23) | `0.5`, `1`, `2` |
| `percepcion.base` | integer/number (decimal) | No (3/23) | p. ej. `236.0` |
| `percepcion.monto` | number (decimal) | No (3/23) | p. ej. `1.18` |
| `percepcion.tipo_operacion` | string | No (1/23) | `2001` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#46 · Crear factura básica**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: tipo_operacion 0101=Venta interna. tip_afe_igv 10=Gravado operación onerosa.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "correlativo": 601,
    "fecha_emision": "2026-08-23",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "forma_pago": "Contado",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20601234567",
        "razon_social": "DISTRIBUIDORA COMERCIAL DEL PACIFICO S.A.C.",
        "direccion": "AV. REPUBLICA DE PANAMA NRO. 3565, SURQUILLO - LIMA"
    },
    "items": [
        {
            "codigo": "PROD-001",
            "descripcion": "Laptop Lenovo ThinkPad E14",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 2360.00,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#47 · Crear factura, codigo producto**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: tipo_operacion 0101=Venta interna. tip_afe_igv 10=Gravado operación onerosa.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
  "serie": "F001",
  "fecha_emision": "2026-08-19",
  "tipo_operacion": "0101",
  "tipo_moneda": "PEN",
  "forma_pago": "Contado",
  "cliente": {
    "tipo_doc": "6",
    "num_doc": "20605145648",
    "razon_social": "TRANSPORTES SAN MARTIN S.A.C.",
    "direccion": "AV. INDUSTRIAL 456 - LIMA"
  },
  "items": [
    {
      "codigo": "SERV-001",
      "cod_producto_sunat": "78181500",
      "descripcion": "Mantenimiento preve",
      "unidad": "ZZ",
      "cantidad": 1,
      "precio_unitario": 354,
      "tip_afe_igv": "10"
    },
    {
      "codigo": "REP-045",
      "cod_producto_sunat": "43211508",
      "descripcion": "Scanner automotriz",
      "unidad": "NIU",
      "cantidad": 1,
      "precio_unitario": 118,
      "tip_afe_igv": "10"
    }
  ]
}
```

- **#48 · Crear factura crédito (con cuotas)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Venta al crédito: forma_pago=Credito con el arreglo de cuotas (fecha y monto). La suma de cuotas debe cuadrar con el importe total.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-08-04",
    "fecha_vencimiento": "2026-10-04",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "forma_pago": "Credito",

    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "CLIENTE SAC",
        "direccion": "AV. AREQUIPA 1234, LIMA"
    },

    "items": [
        {
            "codigo": "P001",
            "descripcion": "Producto",
            "unidad": "NIU",
            "cantidad": 10,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        }
    ],

    "cuotas": [
        {
            "monto": 590,
            "fecha_pago": "2026-09-04"
        },
        {
            "monto": 590,
            "fecha_pago": "2026-11-04"
        }
    ]
}
```

- **#49 · Crear factura exonerada (servicios médicos)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: tip_afe_igv 20=Exonerado. No aplica IGV (sector salud, educación).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-08-04",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "forma_pago": "Contado",
    
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "CLIENTE SAC",
        "direccion": "AV. AREQUIPA 1234, LIMA"
    },
    "items": [
        {
            "codigo": "SERV001",
            "descripcion": "Consulta médica especializada",
            "unidad": "ZZ",
            "cantidad": 1,
            "precio_unitario": 200,
            "tip_afe_igv": "20"
        }
    ]
}
```

- **#50 · Crear factura exportación (tipo 0200)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: tipo_operacion 0200=Exportación. tip_afe_igv 40=Exportación. Moneda USD típica.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-08-04",
    "tipo_operacion": "0200",
    "tipo_moneda": "USD",
    "forma_pago": "Contado",
    
    "cliente": {
        "tipo_doc": "0",
        "num_doc": "0",
        "razon_social": "FOREIGN CLIENT INC",
        "direccion": "5TH AVENUE 1000, NEW YORK, USA"
    },
    "items": [
        {
            "codigo": "EXP001",
            "descripcion": "Producto exportación",
            "unidad": "NIU",
            "cantidad": 12,
            "precio_unitario": 50,
            "tip_afe_igv": "40"
        }
    ]
}
```

- **#51 · Factura inafecta (Tipo 4)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Ítems con afectación IGV inafecta (tip_afe_igv 30–37): no gravan IGV.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-05-07",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",

    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC",
        "direccion": "AV. AREQUIPA 1234, LIMA"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "PROD 1",
            "unidad": "KGM",
            "cantidad": 2,
            "precio_unitario": 50,
            "tip_afe_igv": "30"
        }
    ]
}
```

- **#52 · Factura gratuita**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Operación gratuita (tip_afe_igv 11–21 / 31–36): valor de venta 0 y leyenda de transferencia gratuita.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-06-21",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC",
        "direccion": "AV. AREQUIPA 1234, LIMA"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Mause Razer",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 0,
            "mto_valor_unitario": 100,
            "tip_afe_igv": "11",
            "porcentaje_igv": 18
        }
    ]
}
```

- **#53 · Factura con detracción**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Operación sujeta a detracción (SPOT): incluye el bloque detraccion (código de bien/servicio, porcentaje y monto).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-05-24",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC",
        "direccion": "AV. AREQUIPA 1234, LIMA"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Matenimiento preventivo de PC",
            "unidad": "ZZ",
            "cantidad": 1,
            "precio_unitario": 1000,
            "tip_afe_igv": "10"
        }
    ],
    "detraccion": {
        "tipo_operacion": "1001",
        "cod_bien": "014",
        "cod_medio_pago": "001",
        "cta_banco": "0004-3342343243",
        "porcentaje": 4.00,
        "monto": 37.76
    }
}
```

- **#54 · Factura anticipo**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Factura que aplica anticipos previamente facturados (descuenta el anticipo del total).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-05-24",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC",
        "direccion": "AV. AREQUIPA 1234, LIMA"
    },
    "anticipos": [
        {
            "tipo_doc": "02",
            "serie": "F001",
            "correlativo": "111",
            "monto": 100
        }
    ],
    "items": [
        {
            "codigo": "P001",
            "descripcion": "PROD 1",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#55 · Factura descuento global**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Descuento global a nivel de comprobante que afecta la base imponible.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{

    "serie": "F001",
    "fecha_emision": "2026-05-13",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Cuadernos",
            "unidad": "NIU",
            "cantidad": 10,
            "precio_unitario": 2.36,
            "tip_afe_igv": "10"
        },
        {
            "codigo": "P002",
            "descripcion": "Radio",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 59.00,
            "tip_afe_igv": "10"
        }
    ],
    "descuentos_globales": [
        {
            "cod_tipo": "02",
            "monto": 3.00
        }
    ]
}
```

- **#56 · Factura descuento por línea**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Descuento aplicado por ítem (a nivel de línea).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-05-13",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Cuadernos",
            "unidad": "NIU",
            "cantidad": 10,
            "precio_unitario": 2.36,
            "tip_afe_igv": "10",
            "descuentos": [
                {
                    "cod_tipo": "00",
                    "monto": 4
                }
            ]
        },
        {
            "codigo": "P002",
            "descripcion": "Radio",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 59,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#57 · Factura descuento que NO afecta base**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Descuento referencial (código 00) que NO reduce la base ni el IGV.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-04-20",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC"
    },
    "descuentos_globales": [
        {
            "cod_tipo": "03",
            "monto_base": 100,
            "factor": 0.1,
            "monto": 10
        }
    ],
    "items": [
        {
            "codigo": "P004",
            "descripcion": "PRODUCTO 4",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#58 · Factura ICBPER (bolsas plásticas)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Incluye el ICBPER (impuesto a las bolsas de plástico) por ítem.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-04-20",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "PRODUCTO 1",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        },
        {
            "codigo": "P002",
            "descripcion": "BOLSA DE PLASTICO",
            "unidad": "NIU",
            "cantidad": 4,
            "precio_unitario": 0.059,
            "tip_afe_igv": "10",
            "mto_valor_unitario": 0.05,
            "factor_icbper": 0.20
        }
    ]
}
```

- **#59 · Factura ISC (impuesto selectivo)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Ítems afectos al ISC (Impuesto Selectivo al Consumo).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-04-17",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "PROD CON ISC",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 138.06,
            "tip_afe_igv": "10",
            "porcentaje_isc": 17,
            "tip_sis_isc": "01"
        }
    ]
}
```

- **#60 · Factura IVAP (arroz pilado)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Venta de arroz pilado afecta al IVAP (tip_afe_igv 17).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-05-14",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC"
    },
    "items": [
        {
            "codigo": "A001",
            "descripcion": "SACOS DE ARROZ",
            "unidad": "SA",
            "cantidad": 900,
            "precio_unitario": 104,
            "tip_afe_igv": "17",
            "porcentaje_igv": 4
        }
    ]
}
```

- **#61 · Factura + Guía de Remisión**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Factura que incluye los datos de la guía de remisión asociada.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "tipo_documento": "01",
    "serie": "F001",
    "fecha_emision": "2026-04-17",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
      "tipo_doc": "6",
      "num_doc": "20000000002",
      "razon_social": "EMPRESA X SAC"
    },
    "guias": [
      {
        "tipo_doc": "09",
        "nro_doc": "T001-2"
      }
    ],
    "items": [
      {
        "codigo": "P001",
        "descripcion": "PROD 1",
        "unidad": "NIU",
        "cantidad": 2,
        "precio_unitario": 118,
        "tip_afe_igv": "10"
      }
    ]
  }
```

- **#62 · Factura compleja (todos los campos)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Ejemplo exhaustivo con la mayoría de campos soportados (referencia de integración).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "tipo_documento": "01",
    "serie": "F001",
    "fecha_emision": "2026-04-17",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
      "tipo_doc": "6",
      "num_doc": "20000000002",
      "razon_social": "EMPRESA X SAC"
    },
    "items": [
      {
        "codigo": "P001",
        "descripcion": "PROD 1 - Gravado",
        "unidad": "NIU",
        "cantidad": 2,
        "precio_unitario": 118,
        "tip_afe_igv": "10"
      },
      {
        "codigo": "P002",
        "descripcion": "PROD 2 - Exonerado",
        "unidad": "KGM",
        "cantidad": 2,
        "precio_unitario": 50,
        "tip_afe_igv": "20"
      },
      {
        "codigo": "P003",
        "descripcion": "PROD 3 - Inafecto",
        "unidad": "NIU",
        "cantidad": 2,
        "precio_unitario": 100,
        "tip_afe_igv": "30"
      },
      {
        "codigo": "P004",
        "descripcion": "PROD 4 - Gratuita Gravada (Retiro)",
        "unidad": "NIU",
        "cantidad": 1,
        "precio_unitario": 0,
        "mto_valor_unitario": 100,
        "tip_afe_igv": "13",
        "porcentaje_igv": 18
      },
      {
        "codigo": "P005",
        "descripcion": "PROD 5 - Gratuita Inafecta (Retiro)",
        "unidad": "NIU",
        "cantidad": 2,
        "precio_unitario": 0,
        "mto_valor_unitario": 100,
        "tip_afe_igv": "32"
      }
    ]
  }
```

- **#63 · Factura ICBPER + ítem gratuito**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Combina ICBPER con un ítem gratuito en el mismo comprobante.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "tipo_documento": "01",
    "serie": "F001",
    "fecha_emision": "2026-03-04",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "PRODUCTO 1",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        },
        {
            "codigo": "P002",
            "descripcion": "BOLSA - Gratuita",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 0,
            "mto_valor_unitario": 0.05,
            "tip_afe_igv": "13",
            "factor_icbper": 0.20
        }
    ]
}
```

- **#64 · Factura con contingencia (modo offline)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Emisión en contingencia (offline): se registra y luego se regulariza el envío a SUNAT.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-03-04",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "enviar_automatico": false,
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "PROD 1",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#65 · Factura envío manual (enviar_automatico=false)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Queda en pendiente. Llamar POST /facturas/{id}/enviar para enviar a SUNAT.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-04-19",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "forma_pago": "Contado",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "CLIENTE SAC"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Producto",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        }
    ],
    "enviar_automatico": false
}
```

- **#277 · 0.5% — Entre agentes de percepción**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Factura con percepción del 0,5% (operación entre agentes de percepción designados); la percepción se incluye en la venta (endpoint /facturas).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-04-25",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC",
        "direccion": "AV. AREQUIPA 1234, LIMA"
    },
    "percepcion": {
        "cod_regimen": "03",
        "porcentaje": 0.5,
        "base": 236.00,
        "monto": 1.18
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "COMBUSTIBLE",
            "unidad": "GLL",
            "cantidad": 1,
            "precio_unitario": 236,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#278 · 1% — Venta de bienes (combustible, consumo masivo)**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Factura con percepción del 1% (venta de combustible / bienes de consumo masivo).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-04-25",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC"
    },
    "percepcion": {
        "cod_regimen": "02",
        "porcentaje": 1,
        "base": 236.00,
        "monto": 2.36
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "BIEN DE CONSUMO MASIVO",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 236,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#279 · 2% — Sujeto no designado / consumidor final**: `POST {{base_url}}/facturas`
  - Descripción / regla de negocio: Factura con percepción del 2% (régimen general; a sujeto no designado o consumidor final).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "F001",
    "fecha_emision": "2026-04-25",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA X SAC",
        "direccion": "AV. AREQUIPA 1234, LIMA"
    },
    "percepcion": {
        "tipo_operacion": "2001",
        "cod_regimen": "01",
        "porcentaje": 2,
        "base": 236,
        "monto": 4.72
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "MERCADERIA",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 236,
            "tip_afe_igv": "10"
        }
    ]
}
```


---

## `POST /v1/facturas/{id}/enviar`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01); 12. Envío Manual a SUNAT
- **Solicitudes:** #66, #184
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#66 · Enviar a SUNAT (manual)**: `POST {{base_url}}/facturas/{{id_factura}}/enviar`
  - Descripción / regla de negocio: Para facturas creadas con enviar_automatico=false. Encola el job. Acepta status pendiente o rechazado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#184 · POST /facturas/{id}/enviar**: `POST {{base_url}}/facturas/1/enviar`
  - Descripción / regla de negocio: Funciona para facturas en estado pendiente o rechazado. Rechaza si ya está aceptado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/facturas/{id}/reenviar`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01)
- **Solicitudes:** #67
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#67 · Reenviar a SUNAT (alias)**: `POST {{base_url}}/facturas/1/reenviar`
  - Descripción / regla de negocio: Alias retro-compatible de /enviar.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/facturas/{id}/pagos`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01)
- **Solicitudes:** #68, #69
- **Módulo del sistema:** Ventas › Cobranzas (sincronización de pagos)
- **Decisión de uso:** OPCIONAL: pagos y caja se gestionan en MySQL; sincronizar solo si se usa el panel de cobranzas de la API
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente en la API.
- **Datos a guardar en MySQL:** payments.api_payment_id (si se sincroniza)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `monto` | integer | Sí | p. ej. `118` |
| `fecha` | string | Sí | p. ej. `2026-04-19` |
| `metodo` | string | Sí | `transferencia`, `efectivo` |
| `referencia` | string | No (1/2) | p. ej. `OP 12345` |
| `observacion` | string | No (1/2) | p. ej. `Pago contra entrega` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#68 · Registrar pago en factura**: `POST {{base_url}}/facturas/1/pagos`
  - Descripción / regla de negocio: Registra un pago (total) sobre la factura para el control de cobranzas.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "monto": 118,
    "fecha": "2026-04-19",
    "metodo": "transferencia",
    "referencia": "OP 12345",
    "observacion": "Pago contra entrega"
}
```

- **#69 · Registrar pago parcial**: `POST {{base_url}}/facturas/1/pagos`
  - Descripción / regla de negocio: Registra un pago parcial; actualiza el estado de pago de la factura.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "monto": 50,
    "fecha": "2026-04-19",
    "metodo": "efectivo"
}
```


---

## `GET /v1/facturas`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01)
- **Solicitudes:** #70, #71, #72, #73
- **Módulo del sistema:** Facturación › Conciliación / búsqueda
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin escritura directa; alimenta la conciliación de electronic_documents

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#70 · Listar facturas**: `GET {{base_url}}/facturas?sucursal_id=2&por_pagina=15`
  - Descripción / regla de negocio: Soporta filtros: serie, correlativo, fecha_desde, fecha_hasta, sunat_status, client_num_doc, sucursal_id.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `sucursal_id=2`, `por_pagina=15`
- **#71 · Listar facturas con items y pagos**: `GET {{base_url}}/facturas?con=items,payments&por_pagina=15`
  - Descripción / regla de negocio: Listado con los ítems y pagos relacionados cargados.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `con=items,payments`, `por_pagina=15`
- **#72 · Filtrar facturas rechazadas**: `GET {{base_url}}/facturas?sunat_status=rechazado`
  - Descripción / regla de negocio: Lista solo las facturas en estado rechazado (sunat_status=rechazado).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `sunat_status=rechazado`
- **#73 · Buscar factura por correlativo**: `GET {{base_url}}/facturas?serie=F001&correlativo=2`
  - Descripción / regla de negocio: Busca por serie y correlativo exactos.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `serie=F001`, `correlativo=2`

---

## `GET /v1/facturas/{id}`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01)
- **Solicitudes:** #74
- **Módulo del sistema:** Facturación › Consulta de estado/detalle
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** api_id del documento.
- **Datos a guardar en MySQL:** electronic_documents (sunat_status, códigos y mensajes de respuesta), document_responses

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#74 · Ver factura por ID**: `GET {{base_url}}/facturas/{{id_factura}}`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Body: `(vacío)`

---

## `PUT /v1/facturas/{id}`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01); 13. Actualizar documentos
- **Solicitudes:** #75, #193, #194
- **Módulo del sistema:** Facturación › Gestión de rechazos (corrección y reenvío)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento NO aceptado (pendiente/rechazado). Guías: payload completo.
- **Datos a guardar en MySQL:** electronic_documents (revision+1), electronic_document_items, document_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `cliente` | object | No (2/3) |  |
| `cliente.tipo_doc` | string | No (2/3) | `6` |
| `cliente.num_doc` | string | No (2/3) | p. ej. `20512345678` |
| `cliente.razon_social` | string | No (2/3) | p. ej. `EMPRESA CORREGIDA SAC` |
| `items` | array | No (2/3) |  |
| `items[].codigo` | string | No (2/3) | p. ej. `P001` |
| `items[].descripcion` | string | No (2/3) | p. ej. `Producto corregido` |
| `items[].unidad` | string | No (2/3) | `NIU` |
| `items[].cantidad` | integer | No (2/3) | p. ej. `1` |
| `items[].precio_unitario` | integer | No (2/3) | p. ej. `118` |
| `items[].tip_afe_igv` | string | No (2/3) | `10` |
| `cliente.direccion` | string | No (1/3) | p. ej. `AV. NUEVA 456` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#75 · Actualizar factura (corregir y reenviar)**: `PUT {{base_url}}/facturas/1`
  - Descripción / regla de negocio: Solo permitido si NO está aceptada. Auto-reenvía a SUNAT.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "EMPRESA CORREGIDA SAC"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Producto corregido",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#193 · Corregir factura rechazada (cliente)**: `PUT {{base_url}}/facturas/1`
  - Descripción / regla de negocio: PUT auto-reenvía a SUNAT. Solo permitido si NO está aceptada.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "EMPRESA CORREGIDA SAC",
        "direccion": "AV. NUEVA 456"
    }
}
```

- **#194 · Corregir factura rechazada (items)**: `PUT {{base_url}}/facturas/1`
  - Descripción / regla de negocio: Reemplaza items y recalcula totales.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Producto corregido",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        }
    ]
}
```


---

## `GET /v1/facturas/{id}/xml`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01)
- **Solicitudes:** #76
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#76 · Descargar XML**: `GET {{base_url}}/facturas/{{id_factura}}/xml`
  - Descripción / regla de negocio: Descarga el XML UBL 2.1 firmado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/facturas/{id}/cdr`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01)
- **Solicitudes:** #77
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#77 · Descargar CDR (ZIP de SUNAT)**: `GET {{base_url}}/facturas/{{id_factura}}/cdr`
  - Descripción / regla de negocio: Descarga la Constancia de Recepción (CDR) de SUNAT en formato ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/facturas/{id}/pdf`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01)
- **Solicitudes:** #78, #79, #80, #81
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#78 · Descargar PDF (A4)**: `GET {{base_url}}/facturas/{{id_factura}}/pdf?formato=a4`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `formato=a4`
- **#79 · Descargar PDF (A5)**: `GET {{base_url}}/facturas/{{id_factura}}/pdf?format=a5`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a5`
- **#80 · Descargar PDF (Ticket 80mm)**: `GET {{base_url}}/facturas/{{id_factura}}/pdf?format=ticket-80`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=ticket-80`
- **#81 · Descargar PDF (Ticket 58mm)**: `GET {{base_url}}/facturas/{{id_factura}}/pdf?format=ticket-58`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=ticket-58`

---

## `GET /v1/facturas/{id}/pagos`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01)
- **Solicitudes:** #82
- **Módulo del sistema:** Ventas › Cobranzas (sincronización de pagos)
- **Decisión de uso:** OPCIONAL: pagos y caja se gestionan en MySQL; sincronizar solo si se usa el panel de cobranzas de la API
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente en la API.
- **Datos a guardar en MySQL:** payments.api_payment_id (si se sincroniza)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#82 · Listar pagos de la factura**: `GET {{base_url}}/facturas/1/pagos`
  - Descripción / regla de negocio: Lista los pagos registrados del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `DELETE /v1/facturas/{id}/pagos/{id}`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01)
- **Solicitudes:** #83
- **Módulo del sistema:** Ventas › Cobranzas (sincronización de pagos)
- **Decisión de uso:** OPCIONAL: pagos y caja se gestionan en MySQL; sincronizar solo si se usa el panel de cobranzas de la API
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`, `id`
- **Dependencias:** Documento existente en la API.
- **Datos a guardar en MySQL:** payments.api_payment_id (si se sincroniza)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#83 · Eliminar pago**: `DELETE {{base_url}}/facturas/1/pagos/1`
  - Descripción / regla de negocio: Elimina un pago registrado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/facturas/masivo`

- **Carpeta(s) Postman:** 04. Facturas (Tipo 01)
- **Solicitudes:** #84
- **Módulo del sistema:** Facturación › Emisión masiva
- **Decisión de uso:** DIFERIR (fase posterior)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Series de factura activas; empresa configurada.
- **Datos a guardar en MySQL:** electronic_documents (uno por factura), document_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `facturas` | array | Sí |  |
| `facturas[].serie` | string | Sí | `F001` |
| `facturas[].correlativo` | integer | Sí | p. ej. `701` |
| `facturas[].fecha_emision` | string | Sí | p. ej. `2026-10-23` |
| `facturas[].tipo_operacion` | string | Sí | `0101` |
| `facturas[].tipo_moneda` | string | Sí | `PEN` |
| `facturas[].forma_pago` | string | Sí | `Contado` |
| `facturas[].cliente` | object | Sí |  |
| `facturas[].cliente.tipo_doc` | string | Sí | `6` |
| `facturas[].cliente.num_doc` | string | Sí | p. ej. `20601234567` |
| `facturas[].cliente.razon_social` | string | Sí | p. ej. `EMPRESA DEMO S.A.C.` |
| `facturas[].cliente.direccion` | string | Sí | p. ej. `AV. DEMO 123, LIMA` |
| `facturas[].items` | array | Sí |  |
| `facturas[].items[].codigo` | string | Sí | p. ej. `P-001` |
| `facturas[].items[].descripcion` | string | Sí | p. ej. `Producto 1` |
| `facturas[].items[].unidad` | string | Sí | `NIU` |
| `facturas[].items[].cantidad` | integer | Sí | p. ej. `1` |
| `facturas[].items[].precio_unitario` | integer | Sí | p. ej. `118` |
| `facturas[].items[].tip_afe_igv` | string | Sí | `10` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#84 · Emisión masiva (hasta 100)**: `POST {{base_url}}/facturas/masivo`
  - Descripción / regla de negocio: Emite hasta 100 facturas en una sola llamada. Responde con 'creadas' y 'errores' por índice.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "facturas": [
        {
            "serie": "F001",
            "correlativo": 701,
            "fecha_emision": "2026-10-23",
            "tipo_operacion": "0101",
            "tipo_moneda": "PEN",
            "forma_pago": "Contado",
            "cliente": {
                "tipo_doc": "6",
                "num_doc": "20601234567",
                "razon_social": "EMPRESA DEMO S.A.C.",
                "direccion": "AV. DEMO 123, LIMA"
            },
            "items": [
                {
                    "codigo": "P-001",
                    "descripcion": "Producto 1",
                    "unidad": "NIU",
                    "cantidad": 1,
                    "precio_unitario": 118,
                    "tip_afe_igv": "10"
                }
            ]
        },
        {
            "serie": "F001",
            "correlativo": 702,
            "fecha_emision": "2026-10-23",
            "tipo_operacion": "0101",
            "tipo_moneda": "PEN",
            "forma_pago": "Contado",
            "cliente": {
                "tipo_doc": "6",
                "num_doc": "20481234567",
                "razon_social": "OTRO CLIENTE S.A.",
                "direccion": "JR. OTRO 456, LIMA"
            },
            "items": [
                {
                    "codigo": "P-002",
                    "descripcion": "Producto 2",
                    "unidad": "NIU",
                    "cantidad": 2,
                    "precio_unitario": 59,
                    "tip_afe_igv": "10"
                }
            ]
        }
    ]
}
```


---

## `POST /v1/boletas`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #85, #86, #87, #88, #89, #90, #91, #92
- **Módulo del sistema:** Facturación electrónica › Emisión
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Empresa configurada + certificado + serie activa del tipo. Con solo_registro=true depende de POST /resumenes para llegar a SUNAT.
- **Datos a guardar en MySQL:** electronic_documents, electronic_document_items, electronic_document_installments (cuotas), document_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `B001` |
| `fecha_emision` | string | Sí | p. ej. `2026-08-10` |
| `tipo_moneda` | string | No (3/8) | `PEN` |
| `forma_pago` | string | No (1/8) | `Contado` |
| `cliente` | object | Sí |  |
| `cliente.tipo_doc` | string | Sí | `1`, `0` |
| `cliente.num_doc` | string | Sí | p. ej. `72243561` |
| `cliente.razon_social` | string | Sí | p. ej. `CHAVEZ HUINCHO JORGE` |
| `items` | array | Sí |  |
| `items[].codigo` | string | Sí | p. ej. `P001` |
| `items[].descripcion` | string | Sí | p. ej. `Lapicero` |
| `items[].unidad` | string | Sí | `NIU`, `ZZ` |
| `items[].cantidad` | integer | Sí | p. ej. `2` |
| `items[].precio_unitario` | integer/number (decimal) | Sí | p. ej. `1.5` |
| `items[].tip_afe_igv` | string | Sí | `20`, `10` |
| `solo_registro` | boolean | No (3/8) | `True`, `False` |
| `tipo_operacion` | string | No (2/8) | `0101` |
| `cliente.direccion` | string | No (2/8) | p. ej. `JR. LOS OLIVOS 123` |
| `items[].cod_producto_sunat` | string | No (1/8) | p. ej. `78181500` |
| `enviar_automatico` | boolean | No (1/8) | `False` |
| `anticipos` | array | No (1/8) |  |
| `anticipos[].tipo_doc` | string | No (1/8) | `03` |
| `anticipos[].serie` | string | No (1/8) | `B001` |
| `anticipos[].correlativo` | string | No (1/8) | p. ej. `50` |
| `anticipos[].monto` | integer | No (1/8) | p. ej. `100` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#85 · Boleta básica (DNI, contado)**: `POST {{base_url}}/boletas`
  - Descripción / regla de negocio: Boleta al contado con cliente identificado por DNI.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "B001",
    "fecha_emision": "2026-08-10",
    "tipo_moneda": "PEN",
    "forma_pago": "Contado",
    "cliente": {
        "tipo_doc": "1",
        "num_doc": "72243561",
        "razon_social": "CHAVEZ HUINCHO JORGE"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Lapicero",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 1.50,
            "tip_afe_igv": "20"
        }
    ],
    "solo_registro": true
}
```

- **#86 · Boleta con codigo productos sunat**: `POST {{base_url}}/boletas`
  - Descripción / regla de negocio: Boleta que incluye el código de producto SUNAT por ítem (cat. 25).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "B001",
    "fecha_emision": "2026-08-05",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "1",
        "num_doc": "45678912",
        "razon_social": "JUAN PEREZ ROJAS",
        "direccion": "JR. LOS OLIVOS 123"
    },
    "items": [
        {
            "codigo": "SERV-002",
            "cod_producto_sunat": "78181500",
            "descripcion": "Cambio de aceite y filtros",
            "unidad": "ZZ",
            "cantidad": 1,
            "precio_unitario": 90,
            "tip_afe_igv": "20"
        }
    ],
    "solo_registro": false
}
```

- **#87 · Boleta consumidor final (sin DNI)**: `POST {{base_url}}/boletas`
  - Descripción / regla de negocio: tipo_doc=0 (Otros) para consumidor final sin DNI. SUNAT lo acepta para boletas < S/ 700.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "B001",
    "fecha_emision": "2026-05-11",
    "cliente": {
        "tipo_doc": "0",
        "num_doc": "99999999",
        "razon_social": "CONSUMIDOR FINAL"
    },
    "items": [
        {
            "codigo": "P002",
            "descripcion": "Producto varios",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 12,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#88 · Boleta NRUS (tipo_operacion 0113 — auto)**: `POST {{base_url}}/boletas`
  - Descripción / regla de negocio: Si el tenant tiene tax_regime=nrus, tipo_operacion se setea auto a 0113 e IGV=0.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "B001",
    "fecha_emision": "2026-04-19",
    "cliente": {
        "tipo_doc": "1",
        "num_doc": "12345678",
        "razon_social": "CLIENTE NRUS"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Producto NRUS",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 50,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#89 · Boleta MYPE Restaurantes (10.5% en 2026)**: `POST {{base_url}}/boletas`
  - Descripción / regla de negocio: Para la tasa reducida de restaurantes/hoteles (Ley 31556) configura igv_rate_override en la empresa (ej. 8 o 10.5); el sistema aplica esa tasa a la emisión. Ya no existe el régimen mype_restaurantes.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "B001",
    "fecha_emision": "2026-04-19",
    "cliente": {
        "tipo_doc": "1",
        "num_doc": "12345678",
        "razon_social": "CLIENTE RESTAURANTE"
    },
    "items": [
        {
            "codigo": "PLATO001",
            "descripcion": "Almuerzo ejecutivo",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 27.5,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#90 · Boleta solo registro (envío vía resumen)**: `POST {{base_url}}/boletas`
  - Descripción / regla de negocio: Registra la boleta para Resumen Diario (RC). Flujo: (1) crear con solo_registro=true → queda en estado pendiente y NO se envía individualmente (ni la reenvía el proceso de recuperación automático). (2) Listar las pendientes del día. (3) Generar el Resumen Diario (carpeta Resúmenes) → SUNAT las procesa agrupadas. Para enviar UNA boleta de inmediato usa enviar_automatico=true o POST /boletas/{id}/enviar.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "B001",
    "fecha_emision": "2026-04-25",
    "cliente": {
        "tipo_doc": "1",
        "num_doc": "12345678",
        "razon_social": "CLIENTE"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Producto",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 10,
            "tip_afe_igv": "10"
        }
    ],
    "solo_registro": true
}
```

- **#91 · Boleta envío manual (enviar_automatico=false)**: `POST {{base_url}}/boletas`
  - Descripción / regla de negocio: La boleta queda en "pendiente". Llamar luego POST /boletas/{id}/enviar para enviarla.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "B001",
    "fecha_emision": "2026-04-19",
    "cliente": {
        "tipo_doc": "1",
        "num_doc": "12345678",
        "razon_social": "CLIENTE"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Producto",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 10,
            "tip_afe_igv": "10"
        }
    ],
    "enviar_automatico": false
}
```

- **#92 · Boleta con anticipo**: `POST {{base_url}}/boletas`
  - Descripción / regla de negocio: Boleta con anticipo. El tipo de documento del anticipo es Catálogo 12 = '03' (boleta emitida por anticipos); en factura sería '02'. El sistema resta la base del anticipo y agrega el descuento global tipo 04 que SUNAT exige (regla 3287). Conviene identificar al cliente (DNI/RUC). Probado en beta: ACEPTADO (code 0).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "B001",
    "fecha_emision": "2026-09-10",
    "tipo_operacion": "0101",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "1",
        "num_doc": "12345678",
        "razon_social": "CLIENTE PRUEBA ANTICIPO",
        "direccion": "AV. LIMA 123"
    },
    "anticipos": [
        {
            "tipo_doc": "03",
            "serie": "B001",
            "correlativo": "50",
            "monto": 100
        }
    ],
    "items": [
        {
            "codigo": "P001",
            "descripcion": "PROD 1",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        }
    ]
}
```


---

## `GET /v1/boletas`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #93, #94
- **Módulo del sistema:** Facturación › Conciliación / búsqueda
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin escritura directa; alimenta la conciliación de electronic_documents

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#93 · Listar boletas**: `GET {{base_url}}/boletas?por_pagina=15`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `por_pagina=15`
- **#94 · Listar boletas pendientes (para resumen)**: `GET {{base_url}}/boletas?sunat_status=pendiente`
  - Descripción / regla de negocio: Lista las boletas en estado pendiente que se enviarán por Resumen Diario.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `sunat_status=pendiente`

---

## `GET /v1/boletas/{id}`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #95
- **Módulo del sistema:** Facturación › Consulta de estado/detalle
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** api_id del documento.
- **Datos a guardar en MySQL:** electronic_documents (sunat_status, códigos y mensajes de respuesta), document_responses

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#95 · Ver boleta por ID**: `GET {{base_url}}/boletas/{{id_boleta}}`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `PUT /v1/boletas/{id}`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03); 13. Actualizar documentos
- **Solicitudes:** #96, #195
- **Módulo del sistema:** Facturación › Gestión de rechazos (corrección y reenvío)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento NO aceptado (pendiente/rechazado). Guías: payload completo.
- **Datos a guardar en MySQL:** electronic_documents (revision+1), electronic_document_items, document_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `cliente` | object | Sí |  |
| `cliente.tipo_doc` | string | Sí | `1` |
| `cliente.num_doc` | string | Sí | p. ej. `12345678` |
| `cliente.razon_social` | string | Sí | p. ej. `CLIENTE CORREGIDO` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#96 · Actualizar boleta**: `PUT {{base_url}}/boletas/1`
  - Descripción / regla de negocio: Corrige los datos del comprobante (solo si no fue aceptado) para reenviarlo.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "cliente": {
        "tipo_doc": "1",
        "num_doc": "12345678",
        "razon_social": "CLIENTE CORREGIDO"
    }
}
```

- **#195 · Corregir boleta rechazada**: `PUT {{base_url}}/boletas/1`
  - Descripción / regla de negocio: Corrige los datos de una boleta rechazada para reenviarla.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "cliente": {
        "tipo_doc": "1",
        "num_doc": "12345678",
        "razon_social": "JUAN PEREZ CORREGIDO"
    }
}
```


---

## `DELETE /v1/boletas/{id}`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #97
- **Módulo del sistema:** Facturación › Gestión de boletas no aceptadas
- **Decisión de uso:** ADOPTAR (restringido por permiso)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Boleta no aceptada.
- **Datos a guardar en MySQL:** electronic_documents.status, document_logs

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#97 · Eliminar boleta (solo si no aceptada)**: `DELETE {{base_url}}/boletas/1`
  - Descripción / regla de negocio: Elimina una boleta que aún no fue aceptada por SUNAT.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/boletas/{id}/xml`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #98
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#98 · Descargar XML**: `GET {{base_url}}/boletas/{{id_boleta}}/xml`
  - Descripción / regla de negocio: Descarga el XML UBL 2.1 firmado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/boletas/{id}/cdr`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #99
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#99 · Descargar CDR**: `GET {{base_url}}/boletas/72/cdr`
  - Descripción / regla de negocio: Descarga la Constancia de Recepción (CDR) de SUNAT en formato ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/boletas/{id}/pdf`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #100, #101
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#100 · Descargar PDF A4**: `GET {{base_url}}/boletas/{{id_boleta}}/pdf?format=a4`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a4`
- **#101 · Descargar PDF Ticket 80mm**: `GET {{base_url}}/boletas/{{id_boleta}}/pdf?format=ticket-80`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=ticket-80`

---

## `POST /v1/boletas/{id}/enviar`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03); 12. Envío Manual a SUNAT
- **Solicitudes:** #102, #185
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#102 · Enviar a SUNAT (manual)**: `POST {{base_url}}/boletas/15/enviar`
  - Descripción / regla de negocio: Envía a SUNAT un comprobante en estado pendiente/enviado (envío manual).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#185 · POST /boletas/{id}/enviar**: `POST {{base_url}}/boletas/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT una boleta en estado pendiente.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/boletas/{id}/reenviar`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #103
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#103 · Reenviar a SUNAT**: `POST {{base_url}}/boletas/1/reenviar`
  - Descripción / regla de negocio: Reencola el envío a SUNAT (recuperación ante timeout o caída; no duplica si ya fue aceptado).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/boletas/{id}/pagos`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #104
- **Módulo del sistema:** Ventas › Cobranzas (sincronización de pagos)
- **Decisión de uso:** OPCIONAL: pagos y caja se gestionan en MySQL; sincronizar solo si se usa el panel de cobranzas de la API
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente en la API.
- **Datos a guardar en MySQL:** payments.api_payment_id (si se sincroniza)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `monto` | integer | Sí | p. ej. `35` |
| `fecha` | string | Sí | p. ej. `2026-04-19` |
| `metodo` | string | Sí | `efectivo` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#104 · Registrar pago en boleta**: `POST {{base_url}}/boletas/1/pagos`
  - Descripción / regla de negocio: Registra un pago (total o parcial) para el control de cobranzas.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "monto": 35,
    "fecha": "2026-04-19",
    "metodo": "efectivo"
}
```


---

## `GET /v1/boletas/{id}/pagos`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #105
- **Módulo del sistema:** Ventas › Cobranzas (sincronización de pagos)
- **Decisión de uso:** OPCIONAL: pagos y caja se gestionan en MySQL; sincronizar solo si se usa el panel de cobranzas de la API
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente en la API.
- **Datos a guardar en MySQL:** payments.api_payment_id (si se sincroniza)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#105 · Listar pagos de boleta**: `GET {{base_url}}/boletas/1/pagos`
  - Descripción / regla de negocio: Lista los pagos registrados del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `DELETE /v1/boletas/{id}/pagos/{id}`

- **Carpeta(s) Postman:** 05. Boletas (Tipo 03)
- **Solicitudes:** #106
- **Módulo del sistema:** Ventas › Cobranzas (sincronización de pagos)
- **Decisión de uso:** OPCIONAL: pagos y caja se gestionan en MySQL; sincronizar solo si se usa el panel de cobranzas de la API
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`, `id`
- **Dependencias:** Documento existente en la API.
- **Datos a guardar en MySQL:** payments.api_payment_id (si se sincroniza)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#106 · Eliminar pago**: `DELETE {{base_url}}/boletas/1/pagos/1`
  - Descripción / regla de negocio: Elimina un pago registrado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/notas-credito`

- **Carpeta(s) Postman:** 06. Notas de Crédito (Tipo 07)
- **Solicitudes:** #107, #108, #109, #110, #111, #112
- **Módulo del sistema:** Facturación electrónica › Emisión
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Empresa configurada + certificado + serie activa del tipo. NC: requiere doc_afectado_tipo/serie/correlativo de un comprobante emitido (01 o 03). Serie FC__ (sobre factura) o BC__ (sobre boleta).
- **Datos a guardar en MySQL:** electronic_documents, electronic_document_items, electronic_document_installments (cuotas), document_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `FC01`, `BC01` |
| `fecha_emision` | string | Sí | p. ej. `2026-04-17` |
| `doc_afectado_tipo` | string | Sí | `01`, `03` |
| `doc_afectado_serie` | string | Sí | p. ej. `F001` |
| `doc_afectado_correlativo` | string | Sí | p. ej. `622` |
| `cod_motivo` | string | Sí | `01`, `04`, `06` |
| `des_motivo` | string | Sí | p. ej. `Anulación de la operación` |
| `cliente` | object | Sí |  |
| `cliente.tipo_doc` | string | Sí | `6`, `1` |
| `cliente.num_doc` | string | Sí | p. ej. `20512345678` |
| `cliente.razon_social` | string | Sí | p. ej. `EMPRESA DEMO SAC` |
| `cliente.direccion` | string | No (1/6) | p. ej. `Av. Los Olivos 123, Lima` |
| `items` | array | Sí |  |
| `items[].descripcion` | string | Sí | p. ej. `Producto de prueba` |
| `items[].unidad` | string | Sí | `NIU`, `ZZ` |
| `items[].cantidad` | integer | Sí | p. ej. `2` |
| `items[].precio_unitario` | integer/number (decimal) | Sí | p. ej. `100.0` |
| `items[].tip_afe_igv` | string | Sí | `10` |
| `tipo_moneda` | string | No (2/6) | `USD`, `PEN` |
| `items[].codigo` | string | No (1/6) | p. ej. `P001` |
| `enviar_automatico` | boolean | No (1/6) | `False` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#107 · NC - Anulación total de factura**: `POST {{base_url}}/notas-credito`
  - Descripción / regla de negocio: Nota de crédito que anula por completo una factura (motivo 01).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "FC01",
    "fecha_emision": "2026-04-17",
    "doc_afectado_tipo": "01",
    "doc_afectado_serie": "F001",
    "doc_afectado_correlativo": "622",
    "cod_motivo": "01",
    "des_motivo": "Anulación de la operación",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "EMPRESA DEMO SAC",
        "direccion": "Av. Los Olivos 123, Lima"
    },
    "items": [
        {
            "descripcion": "Producto de prueba",
            "unidad": "NIU",
            "cantidad": 2,
            "precio_unitario": 100.00,
            "tip_afe_igv": "10"
        }
    ]
}
```

- **#108 · NC - Descuento parcial**: `POST {{base_url}}/notas-credito`
  - Descripción / regla de negocio: Nota de crédito por descuento parcial sobre el documento afectado.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "FC01",
    "fecha_emision": "2026-06-25",

    "doc_afectado_tipo": "01",
    "doc_afectado_serie": "F001",
    "doc_afectado_correlativo": "618",

    "cod_motivo": "04",
    "des_motivo": "Descuento por volumen de compra",

    "cliente": {
      "tipo_doc": "6",
      "num_doc": "20000000001",
      "razon_social": "CLIENTE PRUEBA S.A.C."
    },
    "items": [
      {
        "descripcion": "Descuento Producto A",
        "unidad": "NIU",
        "cantidad": 1,
        "precio_unitario": 60.00,
        "tip_afe_igv": "10"
      }
    ]
  }
```

- **#109 · NC - Corrección de precio / devolución parcial**: `POST {{base_url}}/notas-credito`
  - Descripción / regla de negocio: Nota de crédito por corrección de precio o devolución parcial.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "FC01",
    "fecha_emision": "2026-04-17",
    "doc_afectado_tipo": "01",
    "doc_afectado_serie": "F001",
    "doc_afectado_correlativo": "621",
    "cod_motivo": "06",
    "des_motivo": "Devolución parcial de mercadería",
    "cliente": {
      "tipo_doc": "6",
      "num_doc": "20000000001",
      "razon_social": "CLIENTE PRUEBA S.A.C."
    },
    "items": [
      {
        "descripcion": "Producto devuelto X",
        "unidad": "NIU",
        "cantidad": 3,
        "precio_unitario": 25.00,
        "tip_afe_igv": "10"
      },
      {
        "descripcion": "Producto devuelto Y",
        "unidad": "NIU",
        "cantidad": 1,
        "precio_unitario": 80.00,
        "tip_afe_igv": "10"
      }
    ]
  }
```

- **#110 · NC - En dólares (USD)**: `POST {{base_url}}/notas-credito`
  - Descripción / regla de negocio: Nota de crédito emitida en moneda extranjera (USD); debe coincidir con la moneda del documento afectado.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "FC01",
    "fecha_emision": "2026-03-05",
    "tipo_moneda": "USD",
    "doc_afectado_tipo": "01",
    "doc_afectado_serie": "F001",
    "doc_afectado_correlativo": "607",
    "cod_motivo": "01",
    "des_motivo": "Anulación de operación en dólares",
    "cliente": {
      "tipo_doc": "6",
      "num_doc": "20000000001",
      "razon_social": "CLIENTE PRUEBA S.A.C."
    },
    "items": [
      {
        "descripcion": "Consultoría internacional",
        "unidad": "ZZ",
        "cantidad": 1,
        "precio_unitario": 500.00,
        "tip_afe_igv": "10"
      }
    ]
  }
```

- **#111 · NC - Anulación de boleta**: `POST {{base_url}}/notas-credito`
  - Descripción / regla de negocio: Nota de crédito que anula una boleta (doc_afectado_tipo 03).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "BC01",
    "fecha_emision": "2026-04-17",
    "doc_afectado_tipo": "03",
    "doc_afectado_serie": "B001",
    "doc_afectado_correlativo": "4",
    "cod_motivo": "01",
    "des_motivo": "Anulación de la operación",
    "cliente": {
      "tipo_doc": "1",
      "num_doc": "12345678",
      "razon_social": "JUAN PEREZ"
    },
    "items": [
      {
        "descripcion": "Producto vendido",
        "unidad": "NIU",
        "cantidad": 1,
        "precio_unitario": 50.00,
        "tip_afe_igv": "10"
      }
    ]
  }
```

- **#112 · NC envío manual (enviar_automatico=false)**: `POST {{base_url}}/notas-credito`
  - Descripción / regla de negocio: Crea la nota de crédito en estado pendiente (enviar_automatico=false); se envía luego con /enviar.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "FC01",
    "fecha_emision": "2026-04-19",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "CLIENTE SAC"
    },
    "doc_afectado_tipo": "01",
    "doc_afectado_serie": "F001",
    "doc_afectado_correlativo": "620",
    "cod_motivo": "01",
    "des_motivo": "Anulación de la operación",
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Producto a anular",
            "unidad": "NIU",
            "cantidad": 1,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        }
    ],
    "enviar_automatico": false
}
```


---

## `POST /v1/notas-credito/{id}/enviar`

- **Carpeta(s) Postman:** 06. Notas de Crédito (Tipo 07); 12. Envío Manual a SUNAT
- **Solicitudes:** #113, #186
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#113 · Enviar a SUNAT (manual)**: `POST {{base_url}}/notas-credito/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT un comprobante en estado pendiente/enviado (envío manual).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#186 · POST /notas-credito/{id}/enviar**: `POST {{base_url}}/notas-credito/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT una nota de crédito en estado pendiente.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/notas-credito/{id}/reenviar`

- **Carpeta(s) Postman:** 06. Notas de Crédito (Tipo 07)
- **Solicitudes:** #114
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#114 · Reenviar a SUNAT**: `POST {{base_url}}/notas-credito/1/reenviar`
  - Descripción / regla de negocio: Reencola el envío a SUNAT (recuperación ante timeout o caída; no duplica si ya fue aceptado).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/notas-credito`

- **Carpeta(s) Postman:** 06. Notas de Crédito (Tipo 07)
- **Solicitudes:** #115, #116
- **Módulo del sistema:** Facturación › Conciliación / búsqueda
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin escritura directa; alimenta la conciliación de electronic_documents

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#115 · Listar notas de crédito**: `GET {{base_url}}/notas-credito?por_pagina=15`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `por_pagina=15`
- **#116 · Filtrar NC por documento afectado**: `GET {{base_url}}/notas-credito?serie=FC01`
  - Descripción / regla de negocio: Lista las NC que afectan a una serie/correlativo concretos.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `serie=FC01`

---

## `GET /v1/notas-credito/{id}`

- **Carpeta(s) Postman:** 06. Notas de Crédito (Tipo 07)
- **Solicitudes:** #117
- **Módulo del sistema:** Facturación › Consulta de estado/detalle
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** api_id del documento.
- **Datos a guardar en MySQL:** electronic_documents (sunat_status, códigos y mensajes de respuesta), document_responses

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#117 · Ver NC por ID**: `GET {{base_url}}/notas-credito/{{id_NC}}`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `PUT /v1/notas-credito/{id}`

- **Carpeta(s) Postman:** 06. Notas de Crédito (Tipo 07); 13. Actualizar documentos
- **Solicitudes:** #118, #196
- **Módulo del sistema:** Facturación › Gestión de rechazos (corrección y reenvío)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento NO aceptado (pendiente/rechazado). Guías: payload completo.
- **Datos a guardar en MySQL:** electronic_documents (revision+1), electronic_document_items, document_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `des_motivo` | string | Sí | p. ej. `Anulación corregida` |
| `cod_motivo` | string | No (1/2) | `06` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#118 · Actualizar NC rechazada**: `PUT {{base_url}}/notas-credito/1`
  - Descripción / regla de negocio: Corrige los datos del comprobante (solo si no fue aceptado) para reenviarlo.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "des_motivo": "Anulación corregida"
}
```

- **#196 · Corregir nota de crédito**: `PUT {{base_url}}/notas-credito/1`
  - Descripción / regla de negocio: Corrige una nota de crédito rechazada para reenviarla.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "cod_motivo": "06",
    "des_motivo": "Devolución total — corregido"
}
```


---

## `GET /v1/notas-credito/{id}/xml`

- **Carpeta(s) Postman:** 06. Notas de Crédito (Tipo 07)
- **Solicitudes:** #119
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#119 · Descargar XML**: `GET {{base_url}}/notas-credito/1/xml`
  - Descripción / regla de negocio: Descarga el XML UBL 2.1 firmado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/notas-credito/{id}/cdr`

- **Carpeta(s) Postman:** 06. Notas de Crédito (Tipo 07)
- **Solicitudes:** #120
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#120 · Descargar CDR**: `GET {{base_url}}/notas-credito/3/cdr`
  - Descripción / regla de negocio: Descarga la Constancia de Recepción (CDR) de SUNAT en formato ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/notas-credito/{id}/pdf`

- **Carpeta(s) Postman:** 06. Notas de Crédito (Tipo 07)
- **Solicitudes:** #121
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#121 · Descargar PDF**: `GET {{base_url}}/notas-credito/{{id_NC}}/pdf?format=a4`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a4`

---

## `POST /v1/notas-debito`

- **Carpeta(s) Postman:** 07. Notas de Débito (Tipo 08)
- **Solicitudes:** #122, #123, #124, #125, #126
- **Módulo del sistema:** Facturación electrónica › Emisión
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Empresa configurada + certificado + serie activa del tipo. ND: requiere documento afectado (01 o 03). Serie FD__ / BD__.
- **Datos a guardar en MySQL:** electronic_documents, electronic_document_items, electronic_document_installments (cuotas), document_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `FD01`, `BD01` |
| `fecha_emision` | string | Sí | p. ej. `2026-05-05` |
| `doc_afectado_tipo` | string | Sí | `01`, `03` |
| `doc_afectado_serie` | string | Sí | p. ej. `F001` |
| `doc_afectado_correlativo` | string | Sí | p. ej. `611` |
| `cod_motivo` | string | Sí | `01`, `02` |
| `des_motivo` | string | Sí | p. ej. `Intereses por mora` |
| `cliente` | object | Sí |  |
| `cliente.tipo_doc` | string | Sí | `6`, `1` |
| `cliente.num_doc` | string | Sí | p. ej. `20000000001` |
| `cliente.razon_social` | string | Sí | p. ej. `CLIENTE PRUEBA S.A.C.` |
| `items` | array | Sí |  |
| `items[].descripcion` | string | Sí | p. ej. `Interés por pago fuera de plazo` |
| `items[].unidad` | string | Sí | `ZZ` |
| `items[].cantidad` | integer | Sí | p. ej. `1` |
| `items[].precio_unitario` | integer/number (decimal) | Sí | p. ej. `150.0` |
| `items[].tip_afe_igv` | string | Sí | `10` |
| `tipo_moneda` | string | No (1/5) | `PEN` |
| `items[].codigo` | string | No (1/5) | p. ej. `INT001` |
| `enviar_automatico` | boolean | No (1/5) | `False` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#122 · ND — Intereses por mora**: `POST {{base_url}}/notas-debito`
  - Descripción / regla de negocio: Nota de débito por intereses de mora (motivo 01).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "FD01",
    "fecha_emision": "2026-05-05",
    "doc_afectado_tipo": "01",
    "doc_afectado_serie": "F001",
    "doc_afectado_correlativo": "611",
    "cod_motivo": "01",
    "des_motivo": "Intereses por mora",
    "cliente": {
      "tipo_doc": "6",
      "num_doc": "20000000001",
      "razon_social": "CLIENTE PRUEBA S.A.C."
    },
    "items": [
      {
        "descripcion": "Interés por pago fuera de plazo",
        "unidad": "ZZ",
        "cantidad": 1,
        "precio_unitario": 150.00,
        "tip_afe_igv": "10"
      }
    ]
  }
```

- **#123 · ND — Aumento de valor**: `POST {{base_url}}/notas-debito`
  - Descripción / regla de negocio: Nota de débito por aumento en el valor del documento afectado (motivo 02).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "FD01",
    "fecha_emision": "2026-05-06",

    "doc_afectado_tipo": "01",
    "doc_afectado_serie": "F001",
    "doc_afectado_correlativo": "612",


    "cod_motivo": "02",
    "des_motivo": "Aumento en el valor por servicio adicional",


    "cliente": {
      "tipo_doc": "6",
      "num_doc": "20000000001",
      "razon_social": "CLIENTE PRUEBA S.A.C."
    },

    "items": [
      {
        "descripcion": "Servicio de instalación adicional",
        "unidad": "ZZ",
        "cantidad": 1,
        "precio_unitario": 120.00,
        "tip_afe_igv": "10"
      }
    ]
  }
```

- **#124 · ND — Penalidad**: `POST {{base_url}}/notas-debito`
  - Descripción / regla de negocio: Nota de débito por penalidad (motivo según catálogo vigente).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "FD01",
    "fecha_emision": "2026-03-05",
    "doc_afectado_tipo": "01",
    "doc_afectado_serie": "F001",
    "doc_afectado_correlativo": "613",
    "cod_motivo": "02",
    "des_motivo": "Aumento en el valor por servicio adicional",
    "cliente": {
      "tipo_doc": "6",
      "num_doc": "20000000001",
      "razon_social": "CLIENTE PRUEBA S.A.C."
    },
    "items": [
      {
        "descripcion": "Servicio de instalación adicional",
        "unidad": "ZZ",
        "cantidad": 1,
        "precio_unitario": 200.00,
        "tip_afe_igv": "10"
      }
    ]
  }
```

- **#125 · ND — Sobre boleta**: `POST {{base_url}}/notas-debito`
  - Descripción / regla de negocio: Nota de débito que afecta una boleta (doc_afectado_tipo 03).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "BD01",
    "fecha_emision": "2026-03-05",
    "doc_afectado_tipo": "03",
    "doc_afectado_serie": "B001",
    "doc_afectado_correlativo": "9",
    "cod_motivo": "01",
    "des_motivo": "Intereses por mora",
    "cliente": {
      "tipo_doc": "1",
      "num_doc": "12345678",
      "razon_social": "JUAN PEREZ"
    },
    "items": [
      {
        "descripcion": "Interés por pago tardío",
        "unidad": "ZZ",
        "cantidad": 1,
        "precio_unitario": 20.00,
        "tip_afe_igv": "10"
      }
    ]
  }
```

- **#126 · ND envío manual**: `POST {{base_url}}/notas-debito`
  - Descripción / regla de negocio: Crea la nota de débito en estado pendiente (enviar_automatico=false); se envía luego con /enviar.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "FD01",
    "fecha_emision": "2026-04-19",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "CLIENTE SAC"
    },
    "doc_afectado_tipo": "01",
    "doc_afectado_serie": "F001",
    "doc_afectado_correlativo": "615",
    "cod_motivo": "01",
    "des_motivo": "Intereses por mora",
    "items": [
        {
            "codigo": "INT001",
            "descripcion": "Intereses por mora 30 días",
            "unidad": "ZZ",
            "cantidad": 1,
            "precio_unitario": 118,
            "tip_afe_igv": "10"
        }
    ],
    "enviar_automatico": false
}
```


---

## `POST /v1/notas-debito/{id}/enviar`

- **Carpeta(s) Postman:** 07. Notas de Débito (Tipo 08); 12. Envío Manual a SUNAT
- **Solicitudes:** #127, #187
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#127 · Enviar a SUNAT (manual)**: `POST {{base_url}}/notas-debito/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT un comprobante en estado pendiente/enviado (envío manual).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#187 · POST /notas-debito/{id}/enviar**: `POST {{base_url}}/notas-debito/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT una nota de débito en estado pendiente.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/notas-debito/{id}/reenviar`

- **Carpeta(s) Postman:** 07. Notas de Débito (Tipo 08)
- **Solicitudes:** #128
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#128 · Reenviar a SUNAT**: `POST {{base_url}}/notas-debito/1/reenviar`
  - Descripción / regla de negocio: Reencola el envío a SUNAT (recuperación ante timeout o caída; no duplica si ya fue aceptado).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/notas-debito`

- **Carpeta(s) Postman:** 07. Notas de Débito (Tipo 08)
- **Solicitudes:** #129
- **Módulo del sistema:** Facturación › Conciliación / búsqueda
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin escritura directa; alimenta la conciliación de electronic_documents

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#129 · Listar notas de débito**: `GET {{base_url}}/notas-debito?por_pagina=15`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `por_pagina=15`

---

## `GET /v1/notas-debito/{id}`

- **Carpeta(s) Postman:** 07. Notas de Débito (Tipo 08)
- **Solicitudes:** #130
- **Módulo del sistema:** Facturación › Consulta de estado/detalle
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** api_id del documento.
- **Datos a guardar en MySQL:** electronic_documents (sunat_status, códigos y mensajes de respuesta), document_responses

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#130 · Ver ND por ID**: `GET {{base_url}}/notas-debito/1`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `PUT /v1/notas-debito/{id}`

- **Carpeta(s) Postman:** 07. Notas de Débito (Tipo 08); 13. Actualizar documentos
- **Solicitudes:** #131, #197
- **Módulo del sistema:** Facturación › Gestión de rechazos (corrección y reenvío)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento NO aceptado (pendiente/rechazado). Guías: payload completo.
- **Datos a guardar en MySQL:** electronic_documents (revision+1), electronic_document_items, document_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `des_motivo` | string | Sí | p. ej. `Intereses corregidos` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#131 · Actualizar ND rechazada**: `PUT {{base_url}}/notas-debito/1`
  - Descripción / regla de negocio: Corrige los datos del comprobante (solo si no fue aceptado) para reenviarlo.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "des_motivo": "Intereses corregidos"
}
```

- **#197 · Corregir nota de débito**: `PUT {{base_url}}/notas-debito/1`
  - Descripción / regla de negocio: Corrige una nota de débito rechazada para reenviarla.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "des_motivo": "Intereses recalculados"
}
```


---

## `GET /v1/notas-debito/{id}/xml`

- **Carpeta(s) Postman:** 07. Notas de Débito (Tipo 08)
- **Solicitudes:** #132
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#132 · Descargar XML**: `GET {{base_url}}/notas-debito/1/xml`
  - Descripción / regla de negocio: Descarga el XML UBL 2.1 firmado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/notas-debito/{id}/cdr`

- **Carpeta(s) Postman:** 07. Notas de Débito (Tipo 08)
- **Solicitudes:** #133
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#133 · Descargar CDR**: `GET {{base_url}}/notas-debito/1/cdr`
  - Descripción / regla de negocio: Descarga la Constancia de Recepción (CDR) de SUNAT en formato ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/notas-debito/{id}/pdf`

- **Carpeta(s) Postman:** 07. Notas de Débito (Tipo 08)
- **Solicitudes:** #134
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#134 · Descargar PDF**: `GET {{base_url}}/notas-debito/{{id_ND}}/pdf?format=a4`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a4`

---

## `POST /v1/resumenes`

- **Carpeta(s) Postman:** 08. Resumen Diario (RC)
- **Solicitudes:** #135, #136, #137
- **Módulo del sistema:** Facturación › Resumen diario (RC) de boletas
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Boletas pendientes (solo_registro) de la fecha; plazo ≤ 7 días.
- **Datos a guardar en MySQL:** daily_summaries, daily_summary_items, electronic_documents.sunat_status, document_files

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `fecha_resumen` | string | Sí | p. ej. `2026-08-10` |
| `anular` | array | No (1/3) |  |
| `anular[].id` | integer | No (1/3) | p. ej. `15` |
| `anular[].motivo` | string | No (1/3) | p. ej. `Error en el monto del item` |
| `enviar_automatico` | boolean | No (1/3) | `False` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#135 · Crear resumen diario (envío de boletas pendientes)**: `POST {{base_url}}/resumenes`
  - Descripción / regla de negocio: Toma TODAS las boletas pendientes de esa fecha y las envía a SUNAT vía RC. Plazo: día de emisión + 7 días.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_resumen": "2026-08-10"
}
```

- **#136 · Crear resumen ANULACIÓN (anular boletas aceptadas)**: `POST {{base_url}}/resumenes`
  - Descripción / regla de negocio: Las boletas aceptadas se anulan vía RC, no via comunicación de baja. Plazo: 7 días desde emisión.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_resumen": "2026-04-19",
    "anular": [
        {
            "id": 15,
            "motivo": "Error en el monto del item"
        },
        {
            "id": 16,
            "motivo": "Cliente solicita anulación"
        }
    ]
}
```

- **#137 · Resumen envío manual (enviar_automatico=false)**: `POST {{base_url}}/resumenes`
  - Descripción / regla de negocio: Crea el resumen en estado pendiente. Llamar luego POST /resumenes/{id}/enviar.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_resumen": "2026-04-19",
    "enviar_automatico": false
}
```


---

## `GET /v1/resumenes`

- **Carpeta(s) Postman:** 08. Resumen Diario (RC)
- **Solicitudes:** #138, #139, #140
- **Módulo del sistema:** Facturación › Resumen diario (RC) de boletas
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Boletas pendientes (solo_registro) de la fecha; plazo ≤ 7 días.
- **Datos a guardar en MySQL:** daily_summaries, daily_summary_items, electronic_documents.sunat_status, document_files

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#138 · Listar resúmenes**: `GET {{base_url}}/resumenes?por_pagina=15`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `por_pagina=15`
- **#139 · Filtrar por mes**: `GET {{base_url}}/resumenes?mes=2026-04`
  - Descripción / regla de negocio: Listado con el filtro indicado aplicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `mes=2026-04`
- **#140 · Filtrar solo anulaciones**: `GET {{base_url}}/resumenes?tipo=anulacion`
  - Descripción / regla de negocio: Listado con el filtro indicado aplicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `tipo=anulacion`

---

## `GET /v1/resumenes/{id}/estado`

- **Carpeta(s) Postman:** 08. Resumen Diario (RC)
- **Solicitudes:** #141
- **Módulo del sistema:** Facturación › Resumen diario (RC) de boletas
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Boletas pendientes (solo_registro) de la fecha; plazo ≤ 7 días.
- **Datos a guardar en MySQL:** daily_summaries, daily_summary_items, electronic_documents.sunat_status, document_files

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#141 · Consultar estado SUNAT**: `GET {{base_url}}/resumenes/{{id_resumen}}/estado`
  - Descripción / regla de negocio: Resumen completo: incluye estado de cada boleta dentro del RC.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/resumenes/{id}/xml`

- **Carpeta(s) Postman:** 08. Resumen Diario (RC)
- **Solicitudes:** #142
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#142 · Descargar XML**: `GET {{base_url}}/resumenes/{{id_resumen}}/xml`
  - Descripción / regla de negocio: Descarga el XML UBL 2.1 firmado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/resumenes/{id}/cdr`

- **Carpeta(s) Postman:** 08. Resumen Diario (RC)
- **Solicitudes:** #143
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#143 · Descargar CDR**: `GET {{base_url}}/resumenes/1/cdr`
  - Descripción / regla de negocio: Descarga la Constancia de Recepción (CDR) de SUNAT en formato ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/resumenes/{id}/enviar`

- **Carpeta(s) Postman:** 08. Resumen Diario (RC); 12. Envío Manual a SUNAT
- **Solicitudes:** #144, #189
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#144 · Enviar a SUNAT (manual)**: `POST {{base_url}}/resumenes/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT un comprobante en estado pendiente/enviado (envío manual).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#189 · POST /resumenes/{id}/enviar**: `POST {{base_url}}/resumenes/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT un resumen diario en estado pendiente.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/anulaciones`

- **Carpeta(s) Postman:** 09. Comunicación de Baja (RA / RR)
- **Solicitudes:** #145, #146, #147, #148
- **Módulo del sistema:** Facturación › Comunicación de baja (RA)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Documento aceptado, dentro de 7 días; boletas van por RC.
- **Datos a guardar en MySQL:** voided_communications, voided_communication_items, electronic_documents.status, document_files

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `fecha_generacion` | string | Sí | p. ej. `2026-08-05` |
| `fecha_comunicacion` | string | No (2/4) | p. ej. `2026-08-05` |
| `detalles` | array | Sí |  |
| `detalles[].tipo_documento` | string | Sí | `01`, `07`, `08` |
| `detalles[].serie` | string | Sí | `F001`, `FC01`, `FD01` |
| `detalles[].correlativo` | string | Sí | p. ej. `13` |
| `detalles[].motivo` | string | Sí | p. ej. `Error en datos del cliente` |
| `enviar_automatico` | boolean | No (1/4) | `False` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#145 · Anular factura (RA estándar)**: `POST {{base_url}}/anulaciones`
  - Descripción / regla de negocio: Cat. 01 tipos: 01=factura, 03=boleta, 07=NC, 08=ND. Plazo: 7 días desde emisión.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_generacion": "2026-08-05",
    "fecha_comunicacion": "2026-08-05",
    "detalles": [
        {
            "tipo_documento": "01",
            "serie": "F001",
            "correlativo": "13",
            "motivo": "Error en datos del cliente"
        }
    ]
}
```

- **#146 · Anular múltiples documentos en lote**: `POST {{base_url}}/anulaciones`
  - Descripción / regla de negocio: Comunicación de baja (RA) que anula varios comprobantes en una sola comunicación.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_generacion": "2026-04-19",
    "fecha_comunicacion": "2026-04-19",
    "detalles": [
        {
            "tipo_documento": "01",
            "serie": "F001",
            "correlativo": "5",
            "motivo": "Error cliente"
        },
        {
            "tipo_documento": "01",
            "serie": "F001",
            "correlativo": "6",
            "motivo": "Anulación solicitada"
        },
        {
            "tipo_documento": "07",
            "serie": "FC01",
            "correlativo": "2",
            "motivo": "NC errónea"
        },
        {
            "tipo_documento": "08",
            "serie": "FD01",
            "correlativo": "1",
            "motivo": "ND errónea"
        }
    ]
}
```

- **#147 · Anular nota de crédito**: `POST {{base_url}}/anulaciones`
  - Descripción / regla de negocio: Anula una nota de crédito por comunicación de baja (RA).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_generacion": "2026-04-19",
    "detalles": [
        {
            "tipo_documento": "07",
            "serie": "FC01",
            "correlativo": "3",
            "motivo": "NC duplicada"
        }
    ]
}
```

- **#148 · Anular envío manual (enviar_automatico=false)**: `POST {{base_url}}/anulaciones`
  - Descripción / regla de negocio: Crea la comunicación de baja en estado pendiente; se envía luego con /enviar.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_generacion": "2026-04-19",
    "detalles": [
        {
            "tipo_documento": "01",
            "serie": "F001",
            "correlativo": "7",
            "motivo": "Error"
        }
    ],
    "enviar_automatico": false
}
```


---

## `GET /v1/anulaciones`

- **Carpeta(s) Postman:** 09. Comunicación de Baja (RA / RR)
- **Solicitudes:** #149, #150
- **Módulo del sistema:** Facturación › Comunicación de baja (RA)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Documento aceptado, dentro de 7 días; boletas van por RC.
- **Datos a guardar en MySQL:** voided_communications, voided_communication_items, electronic_documents.status, document_files

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#149 · Listar comunicaciones de baja**: `GET {{base_url}}/anulaciones?por_pagina=15`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `por_pagina=15`
- **#150 · Filtrar por estado**: `GET {{base_url}}/anulaciones?estado=aceptado`
  - Descripción / regla de negocio: Listado con el filtro indicado aplicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `estado=aceptado`

---

## `GET /v1/anulaciones/{id}`

- **Carpeta(s) Postman:** 09. Comunicación de Baja (RA / RR)
- **Solicitudes:** #151
- **Módulo del sistema:** Facturación › Consulta de estado/detalle
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** api_id del documento.
- **Datos a guardar en MySQL:** electronic_documents (sunat_status, códigos y mensajes de respuesta), document_responses

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#151 · Ver comunicación por ID**: `GET {{base_url}}/anulaciones/{{id}}`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/anulaciones/{id}/estado`

- **Carpeta(s) Postman:** 09. Comunicación de Baja (RA / RR)
- **Solicitudes:** #152
- **Módulo del sistema:** Facturación › Comunicación de baja (RA)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento aceptado, dentro de 7 días; boletas van por RC.
- **Datos a guardar en MySQL:** voided_communications, voided_communication_items, electronic_documents.status, document_files

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#152 · Consultar estado en SUNAT**: `GET {{base_url}}/anulaciones/{{id_anular}}/estado`
  - Descripción / regla de negocio: Consulta el estado del comprobante en SUNAT (vía ticket o CDR).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/anulaciones/{id}/xml`

- **Carpeta(s) Postman:** 09. Comunicación de Baja (RA / RR)
- **Solicitudes:** #153
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#153 · Descargar XML de la anulación**: `GET {{base_url}}/anulaciones/{{id_anular}}/xml`
  - Descripción / regla de negocio: Descarga el XML UBL 2.1 firmado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/anulaciones/{id}/cdr`

- **Carpeta(s) Postman:** 09. Comunicación de Baja (RA / RR)
- **Solicitudes:** #154
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#154 · Descargar CDR de la anulación**: `GET {{base_url}}/anulaciones/{{id_anular}}/cdr`
  - Descripción / regla de negocio: Descarga la Constancia de Recepción (CDR) de SUNAT en formato ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/anulaciones/{id}/enviar`

- **Carpeta(s) Postman:** 09. Comunicación de Baja (RA / RR); 12. Envío Manual a SUNAT
- **Solicitudes:** #155, #190
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#155 · Enviar a SUNAT (manual)**: `POST {{base_url}}/anulaciones/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT un comprobante en estado pendiente/enviado (envío manual).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#190 · POST /anulaciones/{id}/enviar**: `POST {{base_url}}/anulaciones/1/enviar`
  - Descripción / regla de negocio: Funciona para Comunicación de Baja (RA) y Reversión (RR) — detecta automáticamente cuál es por el identifier.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/guias-remision`

- **Carpeta(s) Postman:** 10. Guía Remisión Remitente (Tipo 09); 11. Guía Remisión Transportista (Tipo 31)
- **Solicitudes:** #156, #157, #158, #159, #160, #161, #171
- **Módulo del sistema:** Guías de remisión (GRR 09 / GRT 31)
- **Decisión de uso:** ADOPTAR (GRR); GRT opcional (empresas de transporte)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Serie T/V activa; ubigeos válidos; para GRT doc_relacionado.
- **Datos a guardar en MySQL:** dispatch_guides, dispatch_guide_items, document_files

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `T001`, `V001` |
| `fecha_emision` | string | Sí | p. ej. `2026-09-04` |
| `destinatario` | object | Sí |  |
| `destinatario.tipo_doc` | string | Sí | `6`, `1` |
| `destinatario.num_doc` | string | Sí | p. ej. `20000000002` |
| `destinatario.razon_social` | string | Sí | p. ej. `EMPRESA DESTINO SAC` |
| `cod_traslado` | string | Sí | `01`, `04` |
| `mod_traslado` | string | Sí | `01`, `02` |
| `fecha_traslado` | string | Sí | p. ej. `2026-09-04` |
| `fecha_de_entrega_al_transportista` | string | No (1/7) | p. ej. `2026-09-04` |
| `peso_total` | integer/number (decimal) | Sí | p. ej. `12.5` |
| `und_peso_total` | string | Sí | `KGM` |
| `partida_ubigeo` | string | Sí | p. ej. `150203` |
| `partida_direccion` | string | Sí | p. ej. `AV ITALIA 123, RIMAC` |
| `llegada_ubigeo` | string | Sí | p. ej. `150101` |
| `llegada_direccion` | string | Sí | p. ej. `AV LIMA 456, CERCADO` |
| `transportista` | object | No (1/7) |  |
| `transportista.tipo_doc` | string | No (1/7) | `6` |
| `transportista.num_doc` | string | No (1/7) | p. ej. `20000000002` |
| `transportista.razon_social` | string | No (1/7) | p. ej. `TRANSPORTES SAC` |
| `transportista.nro_mtc` | string | No (1/7) | p. ej. `0001` |
| `items` | array | Sí |  |
| `items[].codigo` | string | Sí | p. ej. `PROD1` |
| `items[].descripcion` | string | Sí | p. ej. `Producto de prueba` |
| `items[].cantidad` | integer | Sí | p. ej. `2` |
| `items[].unidad` | string | Sí | `NIU`, `ZZ` |
| `num_bultos` | integer | No (3/7) | p. ej. `5` |
| `vehiculo` | object | No (4/7) |  |
| `vehiculo.placa` | string | No (4/7) | p. ej. `ABC123` |
| `vehiculo.secundarios` | array | No (1/7) |  |
| `vehiculo.secundarios[].placa` | string | No (1/7) | p. ej. `XYZ789` |
| `conductor` | array/object | No (3/7) |  |
| `conductor.tipo` | string | No (1/7) | `Principal` |
| `conductor.tipo_doc` | string | No (2/7) | `1` |
| `conductor.num_doc` | string | No (2/7) | p. ej. `44004400` |
| `conductor.nombres` | string | No (2/7) | p. ej. `ROBERTO` |
| `conductor.apellidos` | string | No (2/7) | p. ej. `RODRIGUEZ VALENCIA` |
| `conductor.licencia` | string | No (2/7) | p. ej. `0001122020` |
| `indicadores` | array | No (2/7) |  |
| `partida_ruc` | string | No (1/7) | p. ej. `20604895988` |
| `partida_cod_local` | string | No (1/7) | p. ej. `0000` |
| `llegada_ruc` | string | No (1/7) | p. ej. `20604895988` |
| `llegada_cod_local` | string | No (1/7) | p. ej. `0001` |
| `conductores` | array | No (1/7) |  |
| `conductores[].tipo` | string | No (1/7) | `Principal`, `Secundario` |
| `conductores[].tipo_doc` | string | No (1/7) | `1` |
| `conductores[].num_doc` | string | No (1/7) | p. ej. `44004400` |
| `conductores[].nombres` | string | No (1/7) | p. ej. `CARLOS` |
| `conductores[].apellidos` | string | No (1/7) | p. ej. `GOMEZ TORRES` |
| `conductores[].licencia` | string | No (1/7) | p. ej. `Q44004400` |
| `enviar_automatico` | boolean | No (1/7) | `False` |
| `tipo_documento` | string | No (1/7) | `31` |
| `remitente` | object | No (1/7) |  |
| `remitente.tipo_doc` | string | No (1/7) | `6` |
| `remitente.num_doc` | string | No (1/7) | p. ej. `20512345678` |
| `remitente.razon_social` | string | No (1/7) | p. ej. `EMPRESA REMITENTE SAC` |
| `doc_relacionado` | object | No (1/7) |  |
| `doc_relacionado.tipo_codigo` | string | No (1/7) | `09` |
| `doc_relacionado.numero` | string | No (1/7) | p. ej. `T001-1` |
| `doc_relacionado.ruc_emisor` | string | No (1/7) | p. ej. `20512345678` |
| `vehiculo.nro_circulacion` | string | No (1/7) | p. ej. `ABC321981R` |
| `conductor[].tipo_doc` | string | No (1/7) | `1` |
| `conductor[].num_doc` | string | No (1/7) | p. ej. `12345678` |
| `conductor[].nombres` | string | No (1/7) | p. ej. `JUAN` |
| `conductor[].apellidos` | string | No (1/7) | p. ej. `PEREZ` |
| `conductor[].licencia` | string | No (1/7) | p. ej. `Q12345678` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#156 · GRR — Transporte público**: `POST {{base_url}}/guias-remision`
  - Descripción / regla de negocio: Guía de remisión remitente con transporte público (modalidad 01): se declara el transportista por su RUC.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "T001",
    "fecha_emision": "2026-09-04",
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA DESTINO SAC"
    },
    "cod_traslado": "01",
    "mod_traslado": "01",
    "fecha_traslado": "2026-09-04",
    "fecha_de_entrega_al_transportista": "2026-09-04",
    "peso_total": 12.5,
    "und_peso_total": "KGM",
    "partida_ubigeo": "150203",
    "partida_direccion": "AV ITALIA 123, RIMAC",
    "llegada_ubigeo": "150101",
    "llegada_direccion": "AV LIMA 456, CERCADO",
    "transportista": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "TRANSPORTES SAC",
        "nro_mtc": "0001"
    },
    "items": [
        {
            "codigo": "PROD1",
            "descripcion": "Producto de prueba",
            "cantidad": 2,
            "unidad": "NIU"
        }
    ]
}
```

- **#157 · GRR — Transporte privado**: `POST {{base_url}}/guias-remision`
  - Descripción / regla de negocio: GRR con transporte privado (modalidad 02): el remitente traslada con vehículo y conductor propios.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "T001",
    "fecha_emision": "2026-09-04",
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA DESTINO SAC"
    },
    "cod_traslado": "01",
    "mod_traslado": "02",
    "fecha_traslado": "2026-09-04",
    "peso_total": 50,
    "und_peso_total": "KGM",
    "num_bultos": 5,
    "partida_ubigeo": "150203",
    "partida_direccion": "AV ITALIA 123, RIMAC",
    "llegada_ubigeo": "150101",
    "llegada_direccion": "AV LIMA 456, CERCADO",
    "vehiculo": {
        "placa": "ABC123",
        "secundarios": [
            {
                "placa": "XYZ789"
            }
        ]
    },
    "conductor": {
        "tipo": "Principal",
        "tipo_doc": "1",
        "num_doc": "44004400",
        "nombres": "ROBERTO",
        "apellidos": "RODRIGUEZ VALENCIA",
        "licencia": "0001122020"
    },
    "items": [
        {
            "codigo": "PROD1",
            "descripcion": "Laptop HP ProBook 450",
            "cantidad": 10,
            "unidad": "NIU"
        }
    ]
}
```

- **#158 · GRR — Vehículo menor M1/L**: `POST {{base_url}}/guias-remision`
  - Descripción / regla de negocio: GRR con vehículo menor (categoría M1/L), para traslados que no usan placa de vehículo mayor.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "T001",
    "fecha_emision": "2026-09-04",
    "destinatario": {
        "tipo_doc": "1",
        "num_doc": "44004400",
        "razon_social": "JUAN PEREZ GARCIA"
    },
    "cod_traslado": "01",
    "mod_traslado": "02",
    "fecha_traslado": "2026-09-04",
    "peso_total": 5,
    "und_peso_total": "KGM",
    "indicadores": [
        "SUNAT_Envio_IndicadorTrasladoVehiculoM1L"
    ],
    "partida_ubigeo": "150101",
    "partida_direccion": "AV LIMA 123, CERCADO",
    "llegada_ubigeo": "150203",
    "llegada_direccion": "JR COMERCIO 456, RIMAC",
    "items": [
        {
            "codigo": "PED001",
            "descripcion": "Paquete pequeño delivery",
            "cantidad": 1,
            "unidad": "ZZ"
        }
    ]
}
```

- **#159 · GRR — Entre establecimientos propios**: `POST {{base_url}}/guias-remision`
  - Descripción / regla de negocio: Traslado entre establecimientos del mismo contribuyente (motivo 04).
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "T001",
    "fecha_emision": "2026-09-04",
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20604895988",
        "razon_social": "AGRICOLA Y SERVICIOS GENERALES COROCAS SRL"
    },
    "cod_traslado": "04",
    "mod_traslado": "02",
    "indicadores": [
        "SUNAT_Envio_IndicadorTrasladoVehiculoM1L"
    ],
    "fecha_traslado": "2026-09-04",
    "peso_total": 200,
    "und_peso_total": "KGM",
    "num_bultos": 15,
    "partida_ubigeo": "150203",
    "partida_direccion": "Almacén Central - AV ITALIA 123, RIMAC",
    "partida_ruc": "20604895988",
    "partida_cod_local": "0000",
    "llegada_ubigeo": "150101",
    "llegada_direccion": "Sucursal Lima - AV LIMA 456, CERCADO",
    "llegada_ruc": "20604895988",
    "llegada_cod_local": "0001",
    "items": [
        {
            "codigo": "INV001",
            "descripcion": "Televisor Samsung 55 pulgadas",
            "cantidad": 10,
            "unidad": "NIU"
        },
        {
            "codigo": "INV002",
            "descripcion": "Refrigeradora LG 350L",
            "cantidad": 5,
            "unidad": "NIU"
        }
    ]
}
```

- **#160 · GRR — Múltiples conductores**: `POST {{base_url}}/guias-remision`
  - Descripción / regla de negocio: GRR que declara más de un conductor.
  - Headers: `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "T001",
    "fecha_emision": "2026-09-04",
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "DISTRIBUIDORA NORTE SAC"
    },
    "cod_traslado": "01",
    "mod_traslado": "02",
    "fecha_traslado": "2026-09-04",
    "peso_total": 500,
    "und_peso_total": "KGM",
    "num_bultos": 30,
    "partida_ubigeo": "150101",
    "partida_direccion": "AV ARGENTINA 1500, LIMA",
    "llegada_ubigeo": "130101",
    "llegada_direccion": "AV MANSICHE 500, TRUJILLO",
    "vehiculo": {
        "placa": "D4E567"
    },
    "conductores": [
        {
            "tipo": "Principal",
            "tipo_doc": "1",
            "num_doc": "44004400",
            "nombres": "CARLOS",
            "apellidos": "GOMEZ TORRES",
            "licencia": "Q44004400"
        },
        {
            "tipo": "Secundario",
            "tipo_doc": "1",
            "num_doc": "55005500",
            "nombres": "PEDRO",
            "apellidos": "LOPEZ RUIZ",
            "licencia": "Q55005500"
        }
    ],
    "items": [
        {
            "codigo": "FERT01",
            "descripcion": "Fertilizante NPK 50kg",
            "cantidad": 100,
            "unidad": "NIU"
        }
    ]
}
```

- **#161 · GRR envío manual (enviar_automatico=false)**: `POST {{base_url}}/guias-remision`
  - Descripción / regla de negocio: Crea la guía de remisión en estado pendiente; se envía luego con /enviar.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "T001",
    "fecha_emision": "2026-09-04",
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "CLIENTE FINAL SAC"
    },
    "cod_traslado": "01",
    "mod_traslado": "02",
    "fecha_traslado": "2026-09-04",
    "peso_total": 100.5,
    "und_peso_total": "KGM",
    "partida_ubigeo": "150101",
    "partida_direccion": "AV. ALMACEN 100, LIMA",
    "llegada_ubigeo": "040101",
    "llegada_direccion": "AV. DESTINO 200, AREQUIPA",
    "vehiculo": {
        "placa": "ABC123"
    },
    "conductor": {
        "tipo_doc": "1",
        "num_doc": "12345678",
        "nombres": "JUAN",
        "apellidos": "PEREZ",
        "licencia": "Q12345678"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Cajas de productos",
            "unidad": "NIU",
            "cantidad": 10
        }
    ],
    "enviar_automatico": false
}
```

- **#171 · GRT — Vía endpoint general (tipo_documento=31)**: `POST {{base_url}}/guias-remision`
  - Descripción / regla de negocio: Mismo resultado que el atajo, solo cambia la URL.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "tipo_documento": "31",
    "serie": "V001",
    "fecha_emision": "2026-04-19",
    "remitente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "EMPRESA REMITENTE SAC"
    },
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "EMPRESA DESTINATARIA SAC"
    },
    "doc_relacionado": {
        "tipo_codigo": "09",
        "numero": "T001-1",
        "ruc_emisor": "20512345678"
    },
    "cod_traslado": "01",
    "mod_traslado": "01",
    "fecha_traslado": "2026-04-20",
    "peso_total": 500,
    "und_peso_total": "KGM",
    "partida_ubigeo": "150101",
    "partida_direccion": "AV. ALMACEN 100, LIMA",
    "llegada_ubigeo": "040101",
    "llegada_direccion": "AV. DESTINO 200, AREQUIPA",
    "vehiculo": {
        "placa": "ABC123",
        "nro_circulacion": "ABC321981R"
    },
    "conductor": [
        {
            "tipo_doc": "1",
            "num_doc": "12345678",
            "nombres": "JUAN",
            "apellidos": "PEREZ",
            "licencia": "Q12345678"
        }
    ],
    "items": [
        {
            "codigo": "M001",
            "descripcion": "Mercancia",
            "unidad": "NIU",
            "cantidad": 10
        }
    ]
}
```


---

## `POST /v1/guias-remision/{id}/enviar`

- **Carpeta(s) Postman:** 10. Guía Remisión Remitente (Tipo 09); 11. Guía Remisión Transportista (Tipo 31); 12. Envío Manual a SUNAT
- **Solicitudes:** #162, #183, #188
- **Módulo del sistema:** Facturación › Envío / reintento controlado
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento creado en la API (api_id) en estado pendiente o rechazado.
- **Datos a guardar en MySQL:** electronic_documents.sunat_status, document_logs (intento y respuesta)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#162 · Enviar a SUNAT (manual)**: `POST {{base_url}}/guias-remision/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT un comprobante en estado pendiente/enviado (envío manual).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#183 · Enviar a SUNAT (manual)**: `POST {{base_url}}/guias-remision/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT un comprobante en estado pendiente/enviado (envío manual).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#188 · POST /guias-remision/{id}/enviar**: `POST {{base_url}}/guias-remision/1/enviar`
  - Descripción / regla de negocio: Funciona para GRR (tipo 09) y GRT (tipo 31).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/guias-remision`

- **Carpeta(s) Postman:** 10. Guía Remisión Remitente (Tipo 09); 11. Guía Remisión Transportista (Tipo 31)
- **Solicitudes:** #163, #164, #177
- **Módulo del sistema:** Facturación › Conciliación / búsqueda
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin escritura directa; alimenta la conciliación de electronic_documents

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#163 · Listar guías de remisión**: `GET {{base_url}}/guias-remision?por_pagina=15`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `por_pagina=15`
- **#164 · Filtrar guías por estado**: `GET {{base_url}}/guias-remision?sunat_status=aceptado`
  - Descripción / regla de negocio: Lista las guías filtrando por sunat_status.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `sunat_status=aceptado`
- **#177 · Listar GRT**: `GET {{base_url}}/guias-remision?tipo_documento=31`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `tipo_documento=31`

---

## `PUT /v1/guias-remision/{id}`

- **Carpeta(s) Postman:** 10. Guía Remisión Remitente (Tipo 09); 13. Actualizar documentos
- **Solicitudes:** #165, #198
- **Módulo del sistema:** Facturación › Gestión de rechazos (corrección y reenvío)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento NO aceptado (pendiente/rechazado). Guías: payload completo.
- **Datos a guardar en MySQL:** electronic_documents (revision+1), electronic_document_items, document_logs

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `transportista` | object | Sí |  |
| `transportista.tipo_doc` | string | Sí | `6` |
| `transportista.num_doc` | string | Sí | p. ej. `20987654321` |
| `transportista.razon_social` | string | Sí | p. ej. `TRANSPORTES CORREGIDO SAC` |
| `serie` | string | No (1/2) | `T001` |
| `fecha_emision` | string | No (1/2) | p. ej. `2026-09-04` |
| `destinatario` | object | No (1/2) |  |
| `destinatario.tipo_doc` | string | No (1/2) | `6` |
| `destinatario.num_doc` | string | No (1/2) | p. ej. `20000000002` |
| `destinatario.razon_social` | string | No (1/2) | p. ej. `EMPRESA DESTINO SAC` |
| `cod_traslado` | string | No (1/2) | `01` |
| `mod_traslado` | string | No (1/2) | `01` |
| `fecha_traslado` | string | No (1/2) | p. ej. `2026-09-04` |
| `fecha_de_entrega_al_transportista` | string | No (1/2) | p. ej. `2026-09-04` |
| `peso_total` | number (decimal) | No (1/2) | p. ej. `12.5` |
| `und_peso_total` | string | No (1/2) | `KGM` |
| `partida_ubigeo` | string | No (1/2) | p. ej. `150203` |
| `partida_direccion` | string | No (1/2) | p. ej. `AV ITALIA 123, RIMAC` |
| `llegada_ubigeo` | string | No (1/2) | p. ej. `150101` |
| `llegada_direccion` | string | No (1/2) | p. ej. `AV LIMA 456, CERCADO` |
| `transportista.placa` | string | No (1/2) | p. ej. `XYZ789` |
| `items` | array | No (1/2) |  |
| `items[].codigo` | string | No (1/2) | p. ej. `PROD1` |
| `items[].descripcion` | string | No (1/2) | p. ej. `Producto de prueba` |
| `items[].cantidad` | integer | No (1/2) | p. ej. `2` |
| `items[].unidad` | string | No (1/2) | `NIU` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#165 · Actualizar guía rechazada**: `PUT {{base_url}}/guias-remision/1`
  - Descripción / regla de negocio: Corrige los datos del comprobante (solo si no fue aceptado) para reenviarlo.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "transportista": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "TRANSPORTES CORREGIDO SAC"
    }
}
```

- **#198 · Corregir guía de remisión**: `PUT {{base_url}}/guias-remision/1`
  - Descripción / regla de negocio: A diferencia de facturas/boletas/notas (que aceptan PUT parcial con solo los campos a corregir), la Guía de Remisión requiere el PAYLOAD COMPLETO en el PUT (se revalida y reconstruye todo). Solo se puede editar si está pendiente o rechazada.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "T001",
    "fecha_emision": "2026-09-04",
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20000000002",
        "razon_social": "EMPRESA DESTINO SAC"
    },
    "cod_traslado": "01",
    "mod_traslado": "01",
    "fecha_traslado": "2026-09-04",
    "fecha_de_entrega_al_transportista": "2026-09-04",
    "peso_total": 12.5,
    "und_peso_total": "KGM",
    "partida_ubigeo": "150203",
    "partida_direccion": "AV ITALIA 123, RIMAC",
    "llegada_ubigeo": "150101",
    "llegada_direccion": "AV LIMA 456, CERCADO",
    "transportista": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "TRANSPORTES CORREGIDO SAC",
        "placa": "XYZ789"
    },
    "items": [
        {
            "codigo": "PROD1",
            "descripcion": "Producto de prueba",
            "cantidad": 2,
            "unidad": "NIU"
        }
    ]
}
```


---

## `GET /v1/guias-remision/{id}/xml`

- **Carpeta(s) Postman:** 10. Guía Remisión Remitente (Tipo 09); 11. Guía Remisión Transportista (Tipo 31)
- **Solicitudes:** #166, #179
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#166 · Descargar XML**: `GET {{base_url}}/guias-remision/1/xml`
  - Descripción / regla de negocio: Descarga el XML UBL 2.1 firmado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#179 · Descargar XML**: `GET {{base_url}}/guias-remision/1/xml`
  - Descripción / regla de negocio: Descarga el XML UBL 2.1 firmado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/guias-remision/{id}/cdr`

- **Carpeta(s) Postman:** 10. Guía Remisión Remitente (Tipo 09); 11. Guía Remisión Transportista (Tipo 31)
- **Solicitudes:** #167, #180
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#167 · Descargar CDR**: `GET {{base_url}}/guias-remision/1/cdr`
  - Descripción / regla de negocio: Descarga la Constancia de Recepción (CDR) de SUNAT en formato ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#180 · Descargar CDR**: `GET {{base_url}}/guias-remision/1/cdr`
  - Descripción / regla de negocio: Descarga la Constancia de Recepción (CDR) de SUNAT en formato ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/guias-remision/{id}/pdf`

- **Carpeta(s) Postman:** 10. Guía Remisión Remitente (Tipo 09); 11. Guía Remisión Transportista (Tipo 31)
- **Solicitudes:** #168, #181
- **Módulo del sistema:** Facturación › Descargas (XML/CDR/PDF)
- **Decisión de uso:** ADOPTAR (núcleo)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Documento existente; CDR solo si SUNAT lo procesó.
- **Datos a guardar en MySQL:** document_files (tipo, ruta en disco privado, sha256, tamaño)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#168 · Descargar PDF**: `GET {{base_url}}/guias-remision/{{id_guia}}/pdf?format=a4`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a4`
  - Body: `(vacío)`
- **#181 · Descargar PDF**: `GET {{base_url}}/guias-remision/{{id_guia_t}}/pdf?format=a4`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a4`

---

## `GET /v1/guias-remision/{id}/estado`

- **Carpeta(s) Postman:** 10. Guía Remisión Remitente (Tipo 09); 11. Guía Remisión Transportista (Tipo 31)
- **Solicitudes:** #169, #182
- **Módulo del sistema:** Guías de remisión (GRR 09 / GRT 31)
- **Decisión de uso:** ADOPTAR (GRR); GRT opcional (empresas de transporte)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Serie T/V activa; ubigeos válidos; para GRT doc_relacionado.
- **Datos a guardar en MySQL:** dispatch_guides, dispatch_guide_items, document_files

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#169 · Consultar estado SUNAT (vía ticket)**: `GET {{base_url}}/guias-remision/{{id_guia}}/estado`
  - Descripción / regla de negocio: Las guías usan REST API GRE (no SOAP). Hay que consultar el ticket para saber el resultado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#182 · Consultar estado SUNAT**: `GET {{base_url}}/guias-remision/{{id_guia_t}}/estado`
  - Descripción / regla de negocio: Consulta el estado del comprobante en SUNAT (vía ticket o CDR).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/guias-remision-transportista`

- **Carpeta(s) Postman:** 11. Guía Remisión Transportista (Tipo 31)
- **Solicitudes:** #170, #172, #173, #174, #175, #176
- **Módulo del sistema:** Guías de remisión (GRR 09 / GRT 31)
- **Decisión de uso:** ADOPTAR (GRR); GRT opcional (empresas de transporte)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Serie T/V activa; ubigeos válidos; para GRT doc_relacionado.
- **Datos a guardar en MySQL:** dispatch_guides, dispatch_guide_items, document_files

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `V001` |
| `fecha_emision` | string | Sí | p. ej. `2026-07-01` |
| `remitente` | object | Sí |  |
| `remitente.tipo_doc` | string | Sí | `6` |
| `remitente.num_doc` | string | Sí | p. ej. `20512345678` |
| `remitente.razon_social` | string | Sí | p. ej. `EMPRESA REMITENTE SAC` |
| `destinatario` | object | Sí |  |
| `destinatario.tipo_doc` | string | Sí | `6` |
| `destinatario.num_doc` | string | Sí | p. ej. `20987654321` |
| `destinatario.razon_social` | string | Sí | p. ej. `EMPRESA DESTINATARIA SAC` |
| `doc_relacionado` | object | Sí |  |
| `doc_relacionado.tipo_codigo` | string | Sí | `09`, `50` |
| `doc_relacionado.numero` | string | Sí | p. ej. `T001-2` |
| `doc_relacionado.ruc_emisor` | string | No (5/6) | p. ej. `20512345678` |
| `cod_traslado` | string | Sí | `01`, `08` |
| `mod_traslado` | string | Sí | `01` |
| `fecha_traslado` | string | Sí | p. ej. `2026-07-01` |
| `peso_total` | integer | Sí | p. ej. `500` |
| `und_peso_total` | string | Sí | `KGM` |
| `num_bultos` | integer | No (1/6) | p. ej. `5` |
| `partida_ubigeo` | string | Sí | p. ej. `150101` |
| `partida_direccion` | string | Sí | p. ej. `AV. ALMACEN 100, LIMA` |
| `llegada_ubigeo` | string | Sí | p. ej. `040101` |
| `llegada_direccion` | string | Sí | p. ej. `AV. DESTINO 200, AREQUIPA` |
| `vehiculo` | object | Sí |  |
| `vehiculo.placa` | string | Sí | p. ej. `ABC123` |
| `vehiculo.nro_circulacion` | string | No (2/6) | p. ej. `ABC321981R` |
| `conductor` | array | Sí |  |
| `conductor[].tipo_doc` | string | Sí | `1` |
| `conductor[].num_doc` | string | Sí | p. ej. `12345678` |
| `conductor[].nombres` | string | Sí | p. ej. `JUAN` |
| `conductor[].apellidos` | string | Sí | p. ej. `PEREZ` |
| `conductor[].licencia` | string | Sí | p. ej. `Q12345678` |
| `items` | array | Sí |  |
| `items[].codigo` | string | Sí | p. ej. `M001` |
| `items[].descripcion` | string | Sí | p. ej. `Mercancia transportada` |
| `items[].unidad` | string | Sí | `NIU` |
| `items[].cantidad` | integer | Sí | p. ej. `10` |
| `datos_subcontratador` | object | No (1/6) |  |
| `datos_subcontratador.tipo_doc` | string | No (1/6) | `6` |
| `datos_subcontratador.num_doc` | string | No (1/6) | p. ej. `20111222333` |
| `datos_subcontratador.razon_social` | string | No (1/6) | p. ej. `TRANSPORTES SUBCONTRATADO SAC` |
| `datos_pagador_flete` | object | No (2/6) |  |
| `datos_pagador_flete.tipo` | string | No (2/6) | `subcontratador`, `tercero` |
| `datos_pagador_flete.tipo_doc` | string | No (1/6) | `6` |
| `datos_pagador_flete.num_doc` | string | No (1/6) | p. ej. `20444555666` |
| `datos_pagador_flete.razon_social` | string | No (1/6) | p. ej. `EMPRESA QUE PAGA EL FLETE SAC` |
| `vehiculo.secundarios` | array | No (1/6) |  |
| `vehiculo.secundarios[].placa` | string | No (1/6) | p. ej. `XYZ456` |
| `vehiculo.secundarios[].nro_circulacion` | string | No (1/6) | p. ej. `ABC321981R` |
| `enviar_automatico` | boolean | No (1/6) | `False` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#170 · GRT — Transporte estándar (atajo)**: `POST {{base_url}}/guias-remision-transportista`
  - Descripción / regla de negocio: Endpoint atajo: forza tipo_documento=31. La API requiere remitente (RUC) y doc_relacionado (factura/GRR del remitente).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "V001",
    "fecha_emision": "2026-07-01",
    "remitente": {
      "tipo_doc": "6",
      "num_doc": "20512345678",
      "razon_social": "EMPRESA REMITENTE SAC"
    },
    "destinatario": {
      "tipo_doc": "6",
      "num_doc": "20987654321",
      "razon_social": "EMPRESA DESTINATARIA SAC"
    },
    "doc_relacionado": {
      "tipo_codigo": "09",
      "numero": "T001-2",
      "ruc_emisor": "20512345678"
    },
    "cod_traslado": "01",
    "mod_traslado": "01",
    "fecha_traslado": "2026-07-01",
    "peso_total": 500,
    "und_peso_total": "KGM",
    "num_bultos": 5,
    "partida_ubigeo": "150101",
    "partida_direccion": "AV. ALMACEN 100, LIMA",
    "llegada_ubigeo": "040101",
    "llegada_direccion": "AV. DESTINO 200, AREQUIPA",
    "vehiculo": {
      "placa": "ABC123",
      "nro_circulacion": "ABC321981R"
    },
    "conductor": [
      {
        "tipo_doc": "1",
        "num_doc": "12345678",
        "nombres": "JUAN",
        "apellidos": "PEREZ",
        "licencia": "Q12345678"
      }
    ],
    "items": [
      {
        "codigo": "M001",
        "descripcion": "Mercancia transportada",
        "unidad": "NIU",
        "cantidad": 10
      }
    ]
  }
```

- **#172 · GRT — Subcontratado (yo subcontraté a otro transportista)**: `POST {{base_url}}/guias-remision-transportista`
  - Descripción / regla de negocio: Si subcontratas el transporte, registrar en datos_subcontratador. La API setea automáticamente el indicador.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "V001",
    "fecha_emision": "2026-04-19",
    "remitente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "EMPRESA REMITENTE SAC"
    },
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "EMPRESA DESTINATARIA SAC"
    },
    "doc_relacionado": {
        "tipo_codigo": "09",
        "numero": "T001-1",
        "ruc_emisor": "20512345678"
    },
    "cod_traslado": "01",
    "mod_traslado": "01",
    "fecha_traslado": "2026-04-20",
    "peso_total": 500,
    "und_peso_total": "KGM",
    "partida_ubigeo": "150101",
    "partida_direccion": "AV. ALMACEN 100",
    "llegada_ubigeo": "040101",
    "llegada_direccion": "AV. DESTINO 200",
    "vehiculo": {
        "placa": "ABC123"
    },
    "conductor": [
        {
            "tipo_doc": "1",
            "num_doc": "12345678",
            "nombres": "JUAN",
            "apellidos": "PEREZ",
            "licencia": "Q12345678"
        }
    ],
    "items": [
        {
            "codigo": "M001",
            "descripcion": "Mercancia",
            "unidad": "NIU",
            "cantidad": 10
        }
    ],
    "datos_subcontratador": {
        "tipo_doc": "6",
        "num_doc": "20111222333",
        "razon_social": "TRANSPORTES SUBCONTRATADO SAC"
    },
    "datos_pagador_flete": {
        "tipo": "subcontratador"
    }
}
```

- **#173 · GRT — Pagador del flete = tercero**: `POST {{base_url}}/guias-remision-transportista`
  - Descripción / regla de negocio: tipo: remitente | destinatario | tercero. Si es tercero, datos del tercero requeridos.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "V001",
    "fecha_emision": "2026-04-19",
    "remitente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "EMPRESA REMITENTE SAC"
    },
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "EMPRESA DESTINATARIA SAC"
    },
    "doc_relacionado": {
        "tipo_codigo": "09",
        "numero": "T001-1",
        "ruc_emisor": "20512345678"
    },
    "cod_traslado": "01",
    "mod_traslado": "01",
    "fecha_traslado": "2026-04-20",
    "peso_total": 500,
    "und_peso_total": "KGM",
    "partida_ubigeo": "150101",
    "partida_direccion": "AV. ALMACEN 100",
    "llegada_ubigeo": "040101",
    "llegada_direccion": "AV. DESTINO 200",
    "vehiculo": {
        "placa": "ABC123"
    },
    "conductor": [
        {
            "tipo_doc": "1",
            "num_doc": "12345678",
            "nombres": "JUAN",
            "apellidos": "PEREZ",
            "licencia": "Q12345678"
        }
    ],
    "items": [
        {
            "codigo": "M001",
            "descripcion": "Mercancia",
            "unidad": "NIU",
            "cantidad": 10
        }
    ],
    "datos_pagador_flete": {
        "tipo": "tercero",
        "tipo_doc": "6",
        "num_doc": "20444555666",
        "razon_social": "EMPRESA QUE PAGA EL FLETE SAC"
    }
}
```

- **#174 · GRT — Múltiples conductores y vehículos secundarios**: `POST {{base_url}}/guias-remision-transportista`
  - Descripción / regla de negocio: Recorridos largos suelen necesitar varios conductores y/o vehículos secundarios (acoplados).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "V001",
    "fecha_emision": "2026-04-19",
    "remitente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "EMPRESA REMITENTE SAC"
    },
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "EMPRESA DESTINATARIA SAC"
    },
    "doc_relacionado": {
        "tipo_codigo": "09",
        "numero": "T001-1",
        "ruc_emisor": "20512345678"
    },
    "cod_traslado": "01",
    "mod_traslado": "01",
    "fecha_traslado": "2026-04-20",
    "peso_total": 1000,
    "und_peso_total": "KGM",
    "partida_ubigeo": "150101",
    "partida_direccion": "AV. ALMACEN 100",
    "llegada_ubigeo": "040101",
    "llegada_direccion": "AV. DESTINO 200",
    "vehiculo": {
        "placa": "ABC123",
        "nro_circulacion": "ABC321981R",
        "secundarios": [
            {
                "placa": "XYZ456",
                "nro_circulacion": "ABC321981R"
            }
        ]
    },
    "conductor": [
        {
            "tipo_doc": "1",
            "num_doc": "12345678",
            "nombres": "JUAN",
            "apellidos": "PEREZ",
            "licencia": "Q12345678"
        },
        {
            "tipo_doc": "1",
            "num_doc": "87654321",
            "nombres": "PEDRO",
            "apellidos": "GOMEZ",
            "licencia": "Q87654321"
        }
    ],
    "items": [
        {
            "codigo": "M001",
            "descripcion": "Mercancia",
            "unidad": "NIU",
            "cantidad": 20
        }
    ]
}
```

- **#175 · GRT — DAM (importación/exportación)**: `POST {{base_url}}/guias-remision-transportista`
  - Descripción / regla de negocio: Cat. 61 tipo_codigo: 50=DAM, 04=factura, 49=DUA, 52=otros. cod_traslado=08 importación.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "V001",
    "fecha_emision": "2026-04-19",
    "remitente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "IMPORTADORA SAC"
    },
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "CLIENTE NACIONAL SAC"
    },
    "doc_relacionado": {
        "tipo_codigo": "50",
        "numero": "118-2026-10-123456"
    },
    "cod_traslado": "08",
    "mod_traslado": "01",
    "fecha_traslado": "2026-04-20",
    "peso_total": 2000,
    "und_peso_total": "KGM",
    "partida_ubigeo": "070101",
    "partida_direccion": "PUERTO DEL CALLAO",
    "llegada_ubigeo": "150101",
    "llegada_direccion": "AV. ALMACEN CLIENTE 100",
    "vehiculo": {
        "placa": "ABC123"
    },
    "conductor": [
        {
            "tipo_doc": "1",
            "num_doc": "12345678",
            "nombres": "JUAN",
            "apellidos": "PEREZ",
            "licencia": "Q12345678"
        }
    ],
    "items": [
        {
            "codigo": "IMP001",
            "descripcion": "Mercancía importada",
            "unidad": "NIU",
            "cantidad": 50
        }
    ]
}
```

- **#176 · GRT — Envío manual**: `POST {{base_url}}/guias-remision-transportista`
  - Descripción / regla de negocio: Para revisión visual antes de enviar a SUNAT.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "V001",
    "fecha_emision": "2026-04-19",
    "remitente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "REMITENTE SAC"
    },
    "destinatario": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "DESTINATARIO SAC"
    },
    "doc_relacionado": {
        "tipo_codigo": "09",
        "numero": "T001-1",
        "ruc_emisor": "20512345678"
    },
    "cod_traslado": "01",
    "mod_traslado": "01",
    "fecha_traslado": "2026-04-20",
    "peso_total": 500,
    "und_peso_total": "KGM",
    "partida_ubigeo": "150101",
    "partida_direccion": "AV. ALMACEN 100",
    "llegada_ubigeo": "040101",
    "llegada_direccion": "AV. DESTINO 200",
    "vehiculo": {
        "placa": "ABC123"
    },
    "conductor": [
        {
            "tipo_doc": "1",
            "num_doc": "12345678",
            "nombres": "JUAN",
            "apellidos": "PEREZ",
            "licencia": "Q12345678"
        }
    ],
    "items": [
        {
            "codigo": "M001",
            "descripcion": "Mercancia",
            "unidad": "NIU",
            "cantidad": 10
        }
    ],
    "enviar_automatico": false
}
```


---

## `GET /v1/guias-remision/{id}`

- **Carpeta(s) Postman:** 11. Guía Remisión Transportista (Tipo 31)
- **Solicitudes:** #178
- **Módulo del sistema:** Facturación › Consulta de estado/detalle
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** api_id del documento.
- **Datos a guardar en MySQL:** electronic_documents (sunat_status, códigos y mensajes de respuesta), document_responses

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#178 · Ver GRT por ID**: `GET {{base_url}}/guias-remision/1`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/retenciones/{id}/enviar`

- **Carpeta(s) Postman:** 12. Envío Manual a SUNAT; 18. Retenciones (Tipo 20)
- **Solicitudes:** #191, #276
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#191 · POST /retenciones/{id}/enviar**: `POST {{base_url}}/retenciones/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT una retención en estado pendiente.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#276 · Enviar a SUNAT (manual)**: `POST {{base_url}}/retenciones/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT un comprobante en estado pendiente/enviado (envío manual).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/percepciones/{id}/enviar`

- **Carpeta(s) Postman:** 12. Envío Manual a SUNAT; 19. Percepciones (Tipo 40)
- **Solicitudes:** #192, #283
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#192 · POST /percepciones/{id}/enviar**: `POST {{base_url}}/percepciones/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT una percepción en estado pendiente.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
- **#283 · Enviar a SUNAT (manual)**: `POST {{base_url}}/percepciones/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT un comprobante en estado pendiente/enviado (envío manual).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sunat/estado`

- **Carpeta(s) Postman:** 14. Consultar CPE / CDR
- **Solicitudes:** #199
- **Módulo del sistema:** Monitoreo › Estado SUNAT
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Caché 60 s; api_connection_logs ante cambios de estado

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#199 · Estado de SUNAT (circuit breaker)**: `GET {{base_url}}/sunat/estado`
  - Descripción / regla de negocio: Devuelve el estado del circuit breaker de SUNAT: disponible (bool), circuit (closed|open|half_open), fallas y entorno. Útil para monitoreo y antes de envíos masivos. No requiere body; usa las credenciales del tenant (X-Api-Key / X-Api-Secret).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/consultar-cpe`

- **Carpeta(s) Postman:** 14. Consultar CPE / CDR
- **Solicitudes:** #200, #201, #202, #203
- **Módulo del sistema:** Facturación › Verificación de validez (propios y de proveedores)
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Datos completos del CPE (ruc, tipo, serie, número, fecha, total).
- **Datos a guardar en MySQL:** document_responses (consulta), document_logs

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#200 · Consultar CPE — venta propia**: `GET {{base_url}}/consultar-cpe?ruc_emisor=20100000001&tipo_doc=01&serie=F001&correlativo=1&fecha_emision=2026-04-19&monto_total=118.00`
  - Descripción / regla de negocio: Verifica el estado integrado en SUNAT (más rápido que descargar CDR).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `ruc_emisor=20100000001`, `tipo_doc=01`, `serie=F001`, `correlativo=1`, `fecha_emision=2026-04-19`, `monto_total=118.00`
- **#201 · Consultar CPE — factura de proveedor**: `GET {{base_url}}/consultar-cpe?ruc_emisor=20987654321&tipo_doc=01&serie=F001&correlativo=100&fecha_emision=2026-04-15&monto_total=590.00`
  - Descripción / regla de negocio: Caso típico: verificar antes de pagar a un proveedor.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `ruc_emisor=20987654321`, `tipo_doc=01`, `serie=F001`, `correlativo=100`, `fecha_emision=2026-04-15`, `monto_total=590.00`
- **#202 · Consultar CPE — boleta**: `GET {{base_url}}/consultar-cpe?ruc_emisor=20100000001&tipo_doc=03&serie=B001&correlativo=10&fecha_emision=2026-04-19&monto_total=35.00`
  - Descripción / regla de negocio: Consulta el estado de un CPE integrado en SUNAT (más rápido que descargar la CDR).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `ruc_emisor=20100000001`, `tipo_doc=03`, `serie=B001`, `correlativo=10`, `fecha_emision=2026-04-19`, `monto_total=35.00`
- **#203 · Consultar CPE — nota de crédito**: `GET {{base_url}}/consultar-cpe?ruc_emisor=20100000001&tipo_doc=07&serie=FC01&correlativo=1&fecha_emision=2026-04-19&monto_total=118.00`
  - Descripción / regla de negocio: Consulta el estado de un CPE integrado en SUNAT (más rápido que descargar la CDR).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `ruc_emisor=20100000001`, `tipo_doc=07`, `serie=FC01`, `correlativo=1`, `fecha_emision=2026-04-19`, `monto_total=118.00`

---

## `POST /v1/consultar-cdr`

- **Carpeta(s) Postman:** 14. Consultar CPE / CDR
- **Solicitudes:** #204
- **Módulo del sistema:** Facturación › Recuperación de CDR
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Documento enviado a SUNAT.
- **Datos a guardar en MySQL:** document_files (CDR), document_responses

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `ruc_emisor` | string | Sí | p. ej. `20100000001` |
| `tipo_doc` | string | Sí | `01` |
| `serie` | string | Sí | `F001` |
| `correlativo` | string | Sí | p. ej. `1` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#204 · Consultar CDR (estado vía CDR)**: `POST {{base_url}}/consultar-cdr`
  - Descripción / regla de negocio: Consulta el CDR archivado en SUNAT. Devuelve el ZIP del CDR.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "ruc_emisor": "20100000001",
    "tipo_doc": "01",
    "serie": "F001",
    "correlativo": "1"
}
```


---

## `GET /v1/comprobantes/exportar-zip`

- **Carpeta(s) Postman:** 14. Consultar CPE / CDR
- **Solicitudes:** #205
- **Módulo del sistema:** Reportes › Exportación contable (ZIP)
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Rango de fechas.
- **Datos a guardar en MySQL:** report_exports (registro de la exportación); archivo temporal

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `ruc_emisor` | string | Sí | p. ej. `20100000001` |
| `tipo_doc` | string | Sí | `01` |
| `serie` | string | Sí | `F001` |
| `correlativo` | string | Sí | p. ej. `1` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#205 · Exportar comprobantes**: `GET {{base_url}}/comprobantes/exportar-zip?fecha_desde=2026-05-01&fecha_hasta=2026-05-31&documentos=facturas`
  - Descripción / regla de negocio: Consulta el CDR archivado en SUNAT. Devuelve el ZIP del CDR.
  - Headers: `X-Api-Key`, `X-Api-Secret`
  - Query: `fecha_desde=2026-05-01`, `fecha_hasta=2026-05-31`, `documentos=facturas`
  - Ejemplo de solicitud:

```json
{
    "ruc_emisor": "20100000001",
    "tipo_doc": "01",
    "serie": "F001",
    "correlativo": "1"
}
```


---

## `GET /v1/panel`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #206
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#206 · Panel completo (vista general)**: `GET {{base_url}}/panel`
  - Descripción / regla de negocio: Vista consolidada del mes: KPIs principales + breakdown por SUNAT + aging + top clientes.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/panel/indicadores`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #207
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#207 · Indicadores (hoy / semana / mes / año)**: `GET {{base_url}}/panel/indicadores`
  - Descripción / regla de negocio: KPIs: ventas totales, documentos emitidos, porcentaje de crecimiento vs período anterior.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/panel/estado-sunat`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #208
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#208 · Estado SUNAT (breakdown de aceptados/rechazados)**: `GET {{base_url}}/panel/estado-sunat`
  - Descripción / regla de negocio: Distribución por estado SUNAT (aceptado, rechazado, pendiente) + los últimos rechazos para revisión rápida.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/panel/cobranzas`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #209
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#209 · Cobranzas (aging de cuentas por cobrar)**: `GET {{base_url}}/panel/cobranzas`
  - Descripción / regla de negocio: Documentos por cobrar agrupados por antigüedad: al día, 1-30 días, 31-60, 61-90, 90+ días.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/panel/ventas-mensuales`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #210
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#210 · Ventas mensuales (gráfico 12 meses)**: `GET {{base_url}}/panel/ventas-mensuales`
  - Descripción / regla de negocio: Serie de 12 meses con comparación vs año anterior. Útil para gráficos de línea.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/panel/por-sucursal`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #211
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#211 · Ranking por sucursal**: `GET {{base_url}}/panel/por-sucursal`
  - Descripción / regla de negocio: Ventas agrupadas por sucursal — para comparar rendimiento de locales.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/panel/por-moneda`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #212
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#212 · Desglose por moneda (PEN / USD)**: `GET {{base_url}}/panel/por-moneda`
  - Descripción / regla de negocio: Métricas del panel con el desglose de montos por moneda (PEN/USD).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/panel/clientes`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #213
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#213 · Clientes (top + nuevos + recurrentes)**: `GET {{base_url}}/panel/clientes`
  - Descripción / regla de negocio: Top 10 clientes del mes + clientes nuevos + clientes recurrentes con % retención.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/panel/productos`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #214
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#214 · Productos (top ventas / cantidad)**: `GET {{base_url}}/panel/productos`
  - Descripción / regla de negocio: Productos más vendidos por monto y por cantidad, con análisis de afectación IGV.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/panel/documentos-recientes`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #215
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#215 · Documentos recientes (feed últimos 20)**: `GET {{base_url}}/panel/documentos-recientes`
  - Descripción / regla de negocio: Feed en tiempo real de los últimos 20 comprobantes emitidos.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/panel/alertas`

- **Carpeta(s) Postman:** 15. Panel de Control
- **Solicitudes:** #216
- **Módulo del sistema:** Dashboard › Indicadores fiscales (complementario)
- **Decisión de uso:** OPCIONAL (widget “Estado fiscal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** Sin persistencia (caché 5 min); el dashboard comercial se calcula desde MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#216 · Alertas del sistema**: `GET {{base_url}}/panel/alertas`
  - Descripción / regla de negocio: Alertas activas: rechazos sin resolver, documentos próximos a vencer, series sin stock, etc.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/reportes/registro-ventas`

- **Carpeta(s) Postman:** 16. Reportes
- **Solicitudes:** #217, #224, #225
- **Módulo del sistema:** Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado)
- **Decisión de uso:** ADOPTAR (registro de ventas); resto opcional
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Rango de fechas.
- **Datos a guardar en MySQL:** report_exports

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#217 · Registro de Ventas (mensual SUNAT)**: `GET {{base_url}}/reportes/registro-ventas?fecha_desde=2026-04-01&fecha_hasta=2026-04-30`
  - Descripción / regla de negocio: Reporte oficial de ventas SUNAT. Filtros: desde/hasta (obligatorios).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `fecha_desde=2026-04-01`, `fecha_hasta=2026-04-30`
- **#224 · Registro de Ventas — Excel (.xlsx)**: `GET {{base_url}}/reportes/registro-ventas?fecha_desde=2026-04-01&fecha_hasta=2026-04-30&formato=excel`
  - Descripción / regla de negocio: Descarga el registro de ventas como Excel (.xlsx). Parametro formato = excel | pdf | json. Multiempresa: solo trae los comprobantes de la empresa autenticada.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `fecha_desde=2026-04-01`, `fecha_hasta=2026-04-30`, `formato=excel`
- **#225 · Registro de Ventas — filtro por tipo + estado (Excel)**: `GET {{base_url}}/reportes/registro-ventas?fecha_desde=2026-04-01&fecha_hasta=2026-04-30&tipos[]=01&tipos[]=03&estado_sunat=aceptado&formato=excel`
  - Descripción / regla de negocio: Filtra por tipo de comprobante (tipos[]: 01 factura, 03 boleta, 07 NC, 08 ND; se puede repetir) y por estado_sunat (pendiente|enviado|aceptado|rechazado), y exporta a Excel. Sin tipos[] incluye los cuatro.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `fecha_desde=2026-04-01`, `fecha_hasta=2026-04-30`, `tipos[]=01`, `tipos[]=03`, `estado_sunat=aceptado`, `formato=excel`

---

## `GET /v1/reportes/ventas-consolidado`

- **Carpeta(s) Postman:** 16. Reportes
- **Solicitudes:** #218
- **Módulo del sistema:** Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado)
- **Decisión de uso:** ADOPTAR (registro de ventas); resto opcional
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Rango de fechas.
- **Datos a guardar en MySQL:** report_exports

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#218 · Ventas consolidado**: `GET {{base_url}}/reportes/ventas-consolidado?fecha_desde=2026-04-01&fecha_hasta=2026-04-30`
  - Descripción / regla de negocio: Resumen consolidado: facturas + boletas + notas con totales por moneda.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `fecha_desde=2026-04-01`, `fecha_hasta=2026-04-30`

---

## `GET /v1/reportes/notas`

- **Carpeta(s) Postman:** 16. Reportes
- **Solicitudes:** #219
- **Módulo del sistema:** Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado)
- **Decisión de uso:** ADOPTAR (registro de ventas); resto opcional
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Rango de fechas.
- **Datos a guardar en MySQL:** report_exports

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#219 · Reporte de notas (NC + ND)**: `GET {{base_url}}/reportes/notas?fecha_desde=2026-04-01&fecha_hasta=2026-04-30`
  - Descripción / regla de negocio: Reporte consolidado de notas de crédito y débito del periodo.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `fecha_desde=2026-04-01`, `fecha_hasta=2026-04-30`

---

## `GET /v1/reportes/cobranzas`

- **Carpeta(s) Postman:** 16. Reportes
- **Solicitudes:** #220
- **Módulo del sistema:** Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado)
- **Decisión de uso:** ADOPTAR (registro de ventas); resto opcional
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Rango de fechas.
- **Datos a guardar en MySQL:** report_exports

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#220 · Cobranzas (aging)**: `GET {{base_url}}/reportes/cobranzas?fecha_desde=2026-04-01&fecha_hasta=2026-04-30`
  - Descripción / regla de negocio: Documentos por cobrar agrupados por aging: vencidos, próximos a vencer, al día.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `fecha_desde=2026-04-01`, `fecha_hasta=2026-04-30`

---

## `GET /v1/reportes/documentos-internos`

- **Carpeta(s) Postman:** 16. Reportes
- **Solicitudes:** #221
- **Módulo del sistema:** Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado)
- **Decisión de uso:** ADOPTAR (registro de ventas); resto opcional
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Rango de fechas.
- **Datos a guardar en MySQL:** report_exports

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#221 · Documentos internos (cotizaciones + notas de venta)**: `GET {{base_url}}/reportes/documentos-internos?fecha_desde=2026-04-01&fecha_hasta=2026-04-30`
  - Descripción / regla de negocio: Reporte de documentos internos (cotizaciones y notas de venta).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `fecha_desde=2026-04-01`, `fecha_hasta=2026-04-30`

---

## `GET /v1/reportes/por-cliente`

- **Carpeta(s) Postman:** 16. Reportes
- **Solicitudes:** #222
- **Módulo del sistema:** Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado)
- **Decisión de uso:** ADOPTAR (registro de ventas); resto opcional
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Rango de fechas.
- **Datos a guardar en MySQL:** report_exports

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#222 · Por cliente (detalle de un cliente)**: `GET {{base_url}}/reportes/por-cliente?fecha_desde=2026-04-01&fecha_hasta=2026-04-30&client_num_doc=20512345678`
  - Descripción / regla de negocio: Reporte de ventas detallado por cliente.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `fecha_desde=2026-04-01`, `fecha_hasta=2026-04-30`, `client_num_doc=20512345678`

---

## `GET /v1/reportes/por-sucursal`

- **Carpeta(s) Postman:** 16. Reportes
- **Solicitudes:** #223
- **Módulo del sistema:** Reportes › Reportes fiscales (Registro de Ventas, notas, consolidado)
- **Decisión de uso:** ADOPTAR (registro de ventas); resto opcional
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Rango de fechas.
- **Datos a guardar en MySQL:** report_exports

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#223 · Por sucursal (ranking)**: `GET {{base_url}}/reportes/por-sucursal?fecha_desde=2026-04-01&fecha_hasta=2026-04-30`
  - Descripción / regla de negocio: Reporte comparativo/ranking por sucursal.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `fecha_desde=2026-04-01`, `fecha_hasta=2026-04-30`

---

## `POST /v1/sire/activar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 0. Activación
- **Solicitudes:** #226
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `sol_user` | string | Sí | p. ej. `TU_USUARIO_SOL` |
| `sol_pass` | string | Sí | (secreto) |
| `client_id` | string | Sí | p. ej. `TU_CLIENT_ID_SIRE` |
| `client_secret` | string | Sí | (secreto) |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#226 · Activar SIRE**: `POST {{base_url}}/sire/activar`
  - Descripción / regla de negocio: Primero crear app en SUNAT SOL (Menú SIRE → Registro de aplicaciones). Luego guardar las credenciales aquí.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "sol_user": "TU_USUARIO_SOL",
    "sol_pass": "TU_CLAVE_SOL",
    "client_id": "TU_CLIENT_ID_SIRE",
    "client_secret": "TU_CLIENT_SECRET_SIRE"
}
```


---

## `POST /v1/sire/desactivar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 0. Activación
- **Solicitudes:** #227
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#227 · Desactivar SIRE**: `POST {{base_url}}/sire/desactivar`
  - Descripción / regla de negocio: Limpia credenciales SIRE del tenant. Útil para rotar credenciales o desactivar el módulo.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sire/periodos`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 1. Periodos (5.33)
- **Solicitudes:** #228
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#228 · Listar periodos RCE disponibles**: `GET {{base_url}}/sire/periodos`
  - Descripción / regla de negocio: Periodos abiertos/cerrados en SUNAT (últimos 24 meses).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sire/rce/{periodo}/propuesta`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 2. RCE Flujo Principal
- **Solicitudes:** #229
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#229 · Descargar propuesta (5.34)**: `GET {{base_url}}/sire/rce/{{periodo}}/propuesta`
  - Descripción / regla de negocio: Propuesta inicial de SUNAT basada en comprobantes declarados por los proveedores.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sire/rce/{periodo}/resumen`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 2. RCE Flujo Principal
- **Solicitudes:** #230
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#230 · Descargar resumen (5.35)**: `GET {{base_url}}/sire/rce/{{periodo}}/resumen`
  - Descripción / regla de negocio: Resumen consolidado del periodo con totales y estadísticas.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sire/rce/constancia`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 2. RCE Flujo Principal
- **Solicitudes:** #231
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#231 · Descargar constancia PDF (5.49)**: `GET {{base_url}}/sire/rce/constancia?periodo={{periodo}}`
  - Descripción / regla de negocio: Constancia oficial de presentación en PDF (documento legal).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `periodo={{periodo}}`

---

## `POST /v1/sire/rce/{periodo}/aceptar-propuesta`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 2. RCE Flujo Principal
- **Solicitudes:** #232
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#232 · Aceptar propuesta (5.2)**: `POST {{base_url}}/sire/rce/{{periodo}}/aceptar-propuesta`
  - Descripción / regla de negocio: Acepta la propuesta de SUNAT tal como está. Proceso asíncrono — devuelve ticket.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Body: `[]`

---

## `POST /v1/sire/rce/{periodo}/registrar-preliminar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 2. RCE Flujo Principal
- **Solicitudes:** #233
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#233 · Registrar preliminar (5.4)**: `POST {{base_url}}/sire/rce/{{periodo}}/registrar-preliminar`
  - Descripción / regla de negocio: Registra el RCE preliminar antes de la presentación definitiva.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Body: `[]`

---

## `GET /v1/sire/rce/{periodo}/comprobantes`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 3. Comprobantes locales
- **Solicitudes:** #234
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#234 · Listar comprobantes del periodo**: `GET {{base_url}}/sire/rce/{{periodo}}/comprobantes`
  - Descripción / regla de negocio: Comprobantes descargados del SIRE en BD local. Útil para auditoría.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sire/rce/{periodo}/comprobantes/{id}`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 3. Comprobantes locales
- **Solicitudes:** #235
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`, `id`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#235 · Ver comprobante específico**: `GET {{base_url}}/sire/rce/{{periodo}}/comprobantes/1`
  - Descripción / regla de negocio: Devuelve el detalle del registro.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sire/tickets`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 4. Tickets
- **Solicitudes:** #236
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#236 · Listar tickets pendientes**: `GET {{base_url}}/sire/tickets`
  - Descripción / regla de negocio: Todos los tickets generados por operaciones asíncronas. Estados: pendiente, procesando, completado, error.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sire/tickets/{id}`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 4. Tickets
- **Solicitudes:** #237
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#237 · Ver ticket específico**: `GET {{base_url}}/sire/tickets/{{num_ticket}}`
  - Descripción / regla de negocio: Devuelve el detalle del registro.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/sire/tickets/{id}/refrescar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 4. Tickets
- **Solicitudes:** #238
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#238 · Refrescar estado del ticket**: `POST {{base_url}}/sire/tickets/{{num_ticket}}/refrescar`
  - Descripción / regla de negocio: Fuerza consulta a SUNAT del estado actual del ticket (por si el scheduler no lo ha pooleado).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sire/tickets/{id}/archivo`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 4. Tickets
- **Solicitudes:** #239
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#239 · Descargar archivo del ticket (ZIP)**: `GET {{base_url}}/sire/tickets/{{num_ticket}}/archivo`
  - Descripción / regla de negocio: Si el ticket generó un archivo (propuesta, resumen, CSV), lo descarga como ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/sire/rce/{periodo}/reemplazar-propuesta`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 5. Uploads TUS
- **Solicitudes:** #240, #241
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Body multipart/form-data (#241):**

| Campo | Tipo | Valor de ejemplo |
|---|---|---|
| `archivo` | file | (archivo) |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#240 · Reemplazar propuesta (5.3) — JSON**: `POST {{base_url}}/sire/rce/{{periodo}}/reemplazar-propuesta`
  - Descripción / regla de negocio: Reemplaza TODA la propuesta por el contenido que envías. Contenido en JSON.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```

- **#241 · Reemplazar propuesta (5.3) — Multipart (TXT)**: `POST {{base_url}}/sire/rce/{{periodo}}/reemplazar-propuesta`
  - Descripción / regla de negocio: Alternativa: subir el TXT en formato TUS directamente (sin parsear a JSON).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/sire/rce/{periodo}/no-domiciliados`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 5. Uploads TUS
- **Solicitudes:** #242
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#242 · Cargar No Domiciliados (5.5)**: `POST {{base_url}}/sire/rce/{{periodo}}/no-domiciliados`
  - Descripción / regla de negocio: Agrega comprobantes de proveedores No Domiciliados al RCE.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```


---

## `POST /v1/sire/rce/{periodo}/complementar-propuesta`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 5. Uploads TUS
- **Solicitudes:** #243
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#243 · Complementar propuesta (5.6)**: `POST {{base_url}}/sire/rce/{{periodo}}/complementar-propuesta`
  - Descripción / regla de negocio: Agrega comprobantes NO devueltos en la propuesta de SUNAT (complementarios).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```


---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/actual/cargar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #244
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#244 · Cargar ajustes (5.18/21/24/27)**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/actual/cargar`
  - Descripción / regla de negocio: variant: actual (periodo actual) | anterior (meses previos). Acción cargar = subir datos.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```


---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/actual/enviar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #245
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#245 · Enviar ajustes a SUNAT (5.19/22/25/28)**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/actual/enviar`
  - Descripción / regla de negocio: Tras cargar, envía los ajustes a SUNAT. Proceso asíncrono — devuelve ticket.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Body: `[]`

---

## `GET /v1/sire/rce/{periodo}/ajustes-posteriores/actual/descargar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #246
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#246 · Descargar ajustes (5.45-5.48)**: `GET {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/actual/descargar`
  - Descripción / regla de negocio: Descarga ajustes registrados previamente para auditoría.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/actual/eliminar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #247
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#247 · Eliminar comprobantes del ajuste (5.20/23/26/29)**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/actual/eliminar`
  - Descripción / regla de negocio: Elimina filas específicas del ajuste cargado.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```


---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/no-domiciliados/cargar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #248
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#248 · Cargar ajustes (5.18/21/24/27) — no-domiciliados**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/no-domiciliados/cargar`
  - Descripción / regla de negocio: variant: actual (periodo actual) | anterior (meses previos). Acción cargar = subir datos.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```


---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/no-domiciliados/enviar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #249
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#249 · Enviar ajustes a SUNAT (5.19/22/25/28) — no-domiciliados**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/no-domiciliados/enviar`
  - Descripción / regla de negocio: Tras cargar, envía los ajustes a SUNAT. Proceso asíncrono — devuelve ticket.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Body: `[]`

---

## `GET /v1/sire/rce/{periodo}/ajustes-posteriores/no-domiciliados/descargar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #250
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#250 · Descargar ajustes (5.45-5.48) — no-domiciliados**: `GET {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/no-domiciliados/descargar`
  - Descripción / regla de negocio: Descarga ajustes registrados previamente para auditoría.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/no-domiciliados/eliminar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #251
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#251 · Eliminar comprobantes del ajuste (5.20/23/26/29) — no-domiciliados**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/no-domiciliados/eliminar`
  - Descripción / regla de negocio: Elimina filas específicas del ajuste cargado.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```


---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores/cargar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #252
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#252 · Cargar ajustes (5.18/21/24/27) — periodos-anteriores**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores/cargar`
  - Descripción / regla de negocio: variant: actual (periodo actual) | anterior (meses previos). Acción cargar = subir datos.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```


---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores/enviar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #253
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#253 · Enviar ajustes a SUNAT (5.19/22/25/28) — periodos-anteriores**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores/enviar`
  - Descripción / regla de negocio: Tras cargar, envía los ajustes a SUNAT. Proceso asíncrono — devuelve ticket.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Body: `[]`

---

## `GET /v1/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores/descargar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #254
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#254 · Descargar ajustes (5.45-5.48) — periodos-anteriores**: `GET {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores/descargar`
  - Descripción / regla de negocio: Descarga ajustes registrados previamente para auditoría.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores/eliminar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #255
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#255 · Eliminar comprobantes del ajuste (5.20/23/26/29) — periodos-anteriores**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores/eliminar`
  - Descripción / regla de negocio: Elimina filas específicas del ajuste cargado.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```


---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores-nd/cargar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #256
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#256 · Cargar ajustes (5.18/21/24/27) — periodos-anteriores-nd**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores-nd/cargar`
  - Descripción / regla de negocio: variant: actual (periodo actual) | anterior (meses previos). Acción cargar = subir datos.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```


---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores-nd/enviar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #257
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#257 · Enviar ajustes a SUNAT (5.19/22/25/28) — periodos-anteriores-nd**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores-nd/enviar`
  - Descripción / regla de negocio: Tras cargar, envía los ajustes a SUNAT. Proceso asíncrono — devuelve ticket.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Body: `[]`

---

## `GET /v1/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores-nd/descargar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #258
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#258 · Descargar ajustes (5.45-5.48) — periodos-anteriores-nd**: `GET {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores-nd/descargar`
  - Descripción / regla de negocio: Descarga ajustes registrados previamente para auditoría.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores-nd/eliminar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 6. Ajustes Posteriores
- **Solicitudes:** #259
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `filas` | array | Sí |  |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#259 · Eliminar comprobantes del ajuste (5.20/23/26/29) — periodos-anteriores-nd**: `POST {{base_url}}/sire/rce/{{periodo}}/ajustes-posteriores/periodos-anteriores-nd/eliminar`
  - Descripción / regla de negocio: Elimina filas específicas del ajuste cargado.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "filas": []
}
```


---

## `GET /v1/sire/rce/{periodo}/reconciliar`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 7. Reconciliación
- **Solicitudes:** #260
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#260 · Reconciliar (síncrono)**: `GET {{base_url}}/sire/rce/{{periodo}}/reconciliar`
  - Descripción / regla de negocio: Reporte de diferencias entre comprobantes locales y los declarados en SUNAT. Útil para auditoría.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/sire/rce/{periodo}/reconciliar-async`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 7. Reconciliación
- **Solicitudes:** #261
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#261 · Reconciliar async (encola job)**: `POST {{base_url}}/sire/rce/{{periodo}}/reconciliar-async`
  - Descripción / regla de negocio: Versión asíncrona para periodos con mucho volumen. Devuelve ID de reconciliación.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sire/rce/{periodo}/reconciliaciones`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 7. Reconciliación
- **Solicitudes:** #262
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `periodo`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#262 · Historial de reconciliaciones**: `GET {{base_url}}/sire/rce/{{periodo}}/reconciliaciones`
  - Descripción / regla de negocio: SIRE: lista el historial de reconciliaciones de la empresa.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/sire/rce/reconciliaciones/{id}`

- **Carpeta(s) Postman:** 17. SIRE (Registro de Compras) › 7. Reconciliación
- **Solicitudes:** #263
- **Módulo del sistema:** SIRE (Registro de Compras Electrónico)
- **Decisión de uso:** FUERA DE ALCANCE inicial (módulo Compras/Contabilidad)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** POST /sire/activar con credenciales SOL + aplicación SIRE.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#263 · Ver reconciliación específica**: `GET {{base_url}}/sire/rce/reconciliaciones/1`
  - Descripción / regla de negocio: Devuelve el detalle del registro.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/retenciones`

- **Carpeta(s) Postman:** 18. Retenciones (Tipo 20)
- **Solicitudes:** #264, #265, #266
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `R001` |
| `fecha_emision` | string | Sí | p. ej. `2026-04-25` |
| `regimen` | string | Sí | `01` |
| `tasa` | integer | Sí | `3` |
| `proveedor` | object | Sí |  |
| `proveedor.tipo_doc` | string | Sí | `6` |
| `proveedor.num_doc` | string | Sí | p. ej. `20000000002` |
| `proveedor.razon_social` | string | Sí | p. ej. `EMPRESA X SAC` |
| `documentos` | array | Sí |  |
| `documentos[].tipo_doc` | string | Sí | `01` |
| `documentos[].num_doc` | string | Sí | p. ej. `F001-000034` |
| `documentos[].fecha_emision` | string | Sí | p. ej. `2026-04-20` |
| `documentos[].moneda` | string | Sí | `PEN` |
| `documentos[].imp_total` | integer/number (decimal) | Sí | p. ej. `236.0` |
| `documentos[].fecha_retencion` | string | Sí | p. ej. `2026-04-20` |
| `documentos[].imp_retenido` | number (decimal) | No (1/3) | p. ej. `7.08` |
| `documentos[].imp_pagar` | number (decimal) | No (1/3) | p. ej. `228.92` |
| `documentos[].pagos` | array | Sí |  |
| `documentos[].pagos[].moneda` | string | No (1/3) | `PEN` |
| `documentos[].pagos[].importe` | integer/number (decimal) | Sí | p. ej. `236.0` |
| `documentos[].pagos[].fecha` | string | Sí | p. ej. `2026-04-20` |
| `cod_local` | string | No (2/3) | p. ej. `0000` |
| `enviar_automatico` | boolean | No (1/3) | `False` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#264 · Crear retención (régimen general 3%)**: `POST {{base_url}}/retenciones`
  - Descripción / regla de negocio: Cat. 23 régimen: 01=Tasa Especial 3%. La API calcula imp_retenido si no se envía.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
      "serie": "R001",
      "fecha_emision": "2026-04-25",
      "regimen": "01",
      "tasa": 3,
      "proveedor": {
          "tipo_doc": "6",
          "num_doc": "20000000002",
          "razon_social": "EMPRESA X SAC"
      },
      "documentos": [
          {
              "tipo_doc": "01",
              "num_doc": "F001-000034",
              "fecha_emision": "2026-04-20",
              "moneda": "PEN",
              "imp_total": 236.00,
              "fecha_retencion": "2026-04-20",
              "imp_retenido": 7.08,
              "imp_pagar": 228.92,
              "pagos": [
                  {
                      "moneda": "PEN",
                      "importe": 236.00,
                      "fecha": "2026-04-20"
                  }
              ]
          }
      ]
  }
```

- **#265 · Crear retención múltiples documentos**: `POST {{base_url}}/retenciones`
  - Descripción / regla de negocio: Comprobante de retención que agrupa varios documentos del proveedor en una sola operación.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "R001",
    "fecha_emision": "2026-04-19",
    "cod_local": "0000",
    "proveedor": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "PROVEEDOR SAC"
    },
    "regimen": "01",
    "tasa": 3,
    "documentos": [
        {
            "tipo_doc": "01",
            "num_doc": "F001-100",
            "fecha_emision": "2026-04-15",
            "imp_total": 590,
            "moneda": "PEN",
            "pagos": [
                {
                    "fecha": "2026-04-19",
                    "importe": 590
                }
            ],
            "fecha_retencion": "2026-04-19"
        },
        {
            "tipo_doc": "01",
            "num_doc": "F001-101",
            "fecha_emision": "2026-04-16",
            "imp_total": 1180,
            "moneda": "PEN",
            "pagos": [
                {
                    "fecha": "2026-04-19",
                    "importe": 1180
                }
            ],
            "fecha_retencion": "2026-04-19"
        }
    ]
}
```

- **#266 · Retención envío manual**: `POST {{base_url}}/retenciones`
  - Descripción / regla de negocio: Crea la retención en estado pendiente (enviar_automatico=false); se envía luego con /retenciones/{id}/enviar.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "R001",
    "fecha_emision": "2026-04-19",
    "cod_local": "0000",
    "proveedor": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "PROVEEDOR SAC"
    },
    "regimen": "01",
    "tasa": 3,
    "documentos": [
        {
            "tipo_doc": "01",
            "num_doc": "F001-100",
            "fecha_emision": "2026-04-15",
            "imp_total": 1180,
            "moneda": "PEN",
            "pagos": [
                {
                    "fecha": "2026-04-19",
                    "importe": 1180
                }
            ],
            "fecha_retencion": "2026-04-19"
        }
    ],
    "enviar_automatico": false
}
```


---

## `GET /v1/retenciones`

- **Carpeta(s) Postman:** 18. Retenciones (Tipo 20)
- **Solicitudes:** #267, #268
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#267 · Listar retenciones**: `GET {{base_url}}/retenciones?per_page=15`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `per_page=15`
- **#268 · Filtrar retenciones por proveedor**: `GET {{base_url}}/retenciones?proveedor_num_doc=20987654321`
  - Descripción / regla de negocio: Lista las retenciones de un proveedor por su número de documento.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `proveedor_num_doc=20987654321`

---

## `GET /v1/retenciones/{id}`

- **Carpeta(s) Postman:** 18. Retenciones (Tipo 20)
- **Solicitudes:** #269
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#269 · Ver retención por ID**: `GET {{base_url}}/retenciones/3`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/retenciones/{id}/xml`

- **Carpeta(s) Postman:** 18. Retenciones (Tipo 20)
- **Solicitudes:** #270
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#270 · Descargar XML**: `GET {{base_url}}/retenciones/2/xml`
  - Descripción / regla de negocio: Descarga el XML UBL 2.1 firmado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/retenciones/{id}/cdr`

- **Carpeta(s) Postman:** 18. Retenciones (Tipo 20)
- **Solicitudes:** #271
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#271 · Descargar CDR**: `GET {{base_url}}/retenciones/2/cdr`
  - Descripción / regla de negocio: Descarga la Constancia de Recepción (CDR) de SUNAT en formato ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/retenciones/{id}/pdf`

- **Carpeta(s) Postman:** 18. Retenciones (Tipo 20)
- **Solicitudes:** #272, #273, #274, #275
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#272 · Descargar PDF a4**: `GET {{base_url}}/retenciones/3/pdf?format=a4`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a4`
- **#273 · Descargar PDF a5**: `GET {{base_url}}/retenciones/2/pdf?format=a5`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a5`
- **#274 · Descargar PDF 58 MM**: `GET {{base_url}}/retenciones/2/pdf?format=ticket-58`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=ticket-58`
- **#275 · Descargar PDF 80 MM**: `GET {{base_url}}/retenciones/2/pdf?format=ticket-80`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=ticket-80`

---

## `POST /v1/percepciones`

- **Carpeta(s) Postman:** 19. Percepciones (Tipo 40)
- **Solicitudes:** #280, #281, #282
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `P001` |
| `fecha_emision` | string | Sí | p. ej. `2026-04-19` |
| `cod_local` | string | Sí | p. ej. `0000` |
| `cliente` | object | Sí |  |
| `cliente.tipo_doc` | string | Sí | `6` |
| `cliente.num_doc` | string | Sí | p. ej. `20987654321` |
| `cliente.razon_social` | string | Sí | p. ej. `CLIENTE SAC` |
| `cliente.direccion` | string | No (1/3) | p. ej. `AV. CLIENTE 100` |
| `regimen` | string | Sí | `01`, `02` |
| `tasa` | integer | Sí | `2`, `1` |
| `observacion` | string | No (2/3) | p. ej. `Percepción venta interna` |
| `documentos` | array | Sí |  |
| `documentos[].tipo_doc` | string | Sí | `01` |
| `documentos[].num_doc` | string | Sí | p. ej. `F001-100` |
| `documentos[].fecha_emision` | string | Sí | p. ej. `2026-04-15` |
| `documentos[].imp_total` | integer | Sí | p. ej. `1180` |
| `documentos[].moneda` | string | Sí | `PEN` |
| `documentos[].fecha_percepcion` | string | Sí | p. ej. `2026-04-19` |
| `documentos[].cobros` | array | Sí |  |
| `documentos[].cobros[].fecha` | string | Sí | p. ej. `2026-04-19` |
| `documentos[].cobros[].importe` | integer | Sí | p. ej. `1180` |
| `enviar_automatico` | boolean | No (1/3) | `False` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#280 · Crear percepción venta interna (2%)**: `POST {{base_url}}/percepciones`
  - Descripción / regla de negocio: Cat. 22 régimen: 01=Venta interna. Tasas: 0.5% entre agentes percepción, 1% bienes consumo masivo, 2% combustible.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "P001",
    "fecha_emision": "2026-04-19",
    "cod_local": "0000",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "CLIENTE SAC",
        "direccion": "AV. CLIENTE 100"
    },
    "regimen": "01",
    "tasa": 2,
    "observacion": "Percepción venta interna",
    "documentos": [
        {
            "tipo_doc": "01",
            "num_doc": "F001-100",
            "fecha_emision": "2026-04-15",
            "imp_total": 1180,
            "moneda": "PEN",
            "fecha_percepcion": "2026-04-19",
            "cobros": [
                {
                    "fecha": "2026-04-19",
                    "importe": 1180
                }
            ]
        }
    ]
}
```

- **#281 · Crear percepción combustible (1%)**: `POST {{base_url}}/percepciones`
  - Descripción / regla de negocio: Régimen 02 = Combustible. Tasa 2%.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "P001",
    "fecha_emision": "2026-04-19",
    "cod_local": "0000",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "CLIENTE SAC"
    },
    "regimen": "02",
    "tasa": 1,
    "observacion": "Percepción combustible",
    "documentos": [
        {
            "tipo_doc": "01",
            "num_doc": "F001-100",
            "fecha_emision": "2026-04-15",
            "imp_total": 5900,
            "moneda": "PEN",
            "fecha_percepcion": "2026-04-19",
            "cobros": [
                {
                    "fecha": "2026-04-19",
                    "importe": 5900
                }
            ]
        }
    ]
}
```

- **#282 · Percepción envío manual**: `POST {{base_url}}/percepciones`
  - Descripción / regla de negocio: Crea el comprobante de percepción (tipo 40) en estado pendiente (enviar_automatico=false); se envía luego con /percepciones/{id}/enviar.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "serie": "P001",
    "fecha_emision": "2026-04-19",
    "cod_local": "0000",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20987654321",
        "razon_social": "CLIENTE SAC"
    },
    "regimen": "01",
    "tasa": 2,
    "documentos": [
        {
            "tipo_doc": "01",
            "num_doc": "F001-100",
            "fecha_emision": "2026-04-15",
            "imp_total": 1180,
            "moneda": "PEN",
            "fecha_percepcion": "2026-04-19",
            "cobros": [
                {
                    "fecha": "2026-04-19",
                    "importe": 1180
                }
            ]
        }
    ],
    "enviar_automatico": false
}
```


---

## `GET /v1/percepciones`

- **Carpeta(s) Postman:** 19. Percepciones (Tipo 40)
- **Solicitudes:** #284, #285
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#284 · Listar percepciones**: `GET {{base_url}}/percepciones?per_page=15`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `per_page=15`
- **#285 · Filtrar percepciones por cliente**: `GET {{base_url}}/percepciones?cliente_num_doc=20987654321`
  - Descripción / regla de negocio: Lista las percepciones de un cliente por su número de documento.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `cliente_num_doc=20987654321`

---

## `GET /v1/percepciones/{id}`

- **Carpeta(s) Postman:** 19. Percepciones (Tipo 40)
- **Solicitudes:** #286
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#286 · Ver percepción por ID**: `GET {{base_url}}/percepciones/1`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/percepciones/{id}/xml`

- **Carpeta(s) Postman:** 19. Percepciones (Tipo 40)
- **Solicitudes:** #287
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#287 · Descargar XML**: `GET {{base_url}}/percepciones/1/xml`
  - Descripción / regla de negocio: Descarga el XML UBL 2.1 firmado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/percepciones/{id}/cdr`

- **Carpeta(s) Postman:** 19. Percepciones (Tipo 40)
- **Solicitudes:** #288
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#288 · Descargar CDR**: `GET {{base_url}}/percepciones/1/cdr`
  - Descripción / regla de negocio: Descarga la Constancia de Recepción (CDR) de SUNAT en formato ZIP.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/percepciones/{id}/pdf`

- **Carpeta(s) Postman:** 19. Percepciones (Tipo 40)
- **Solicitudes:** #289, #290, #291, #292
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#289 · Descargar PDF a4**: `GET {{base_url}}/percepciones/1/pdf?format=a4`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a4`
- **#290 · Descargar PDF a5**: `GET {{base_url}}/percepciones/1/pdf?format=a5`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a5`
- **#291 · Descargar PDF 58 MM**: `GET {{base_url}}/percepciones/1/pdf?format=ticket-58`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=ticket-58`
- **#292 · Descargar PDF 80 MM**: `GET {{base_url}}/percepciones/1/pdf?format=ticket-80`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=ticket-80`

---

## `POST /v1/reversiones`

- **Carpeta(s) Postman:** 20. Reversión (RR)
- **Solicitudes:** #293, #294, #295, #296
- **Módulo del sistema:** Comprobantes de retención/percepción (solo agentes designados)
- **Decisión de uso:** FUERA DE ALCANCE inicial (opcional por empresa)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Empresa designada como agente; serie R/P.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `fecha_generacion` | string | Sí | p. ej. `2026-04-20` |
| `fecha_comunicacion` | string | No (1/4) | p. ej. `2026-04-20` |
| `detalles` | array | Sí |  |
| `detalles[].tipo_documento` | string | Sí | `20`, `40` |
| `detalles[].serie` | string | Sí | `R001`, `P001` |
| `detalles[].correlativo` | string | Sí | p. ej. `1` |
| `detalles[].motivo` | string | Sí | p. ej. `Error en datos del proveedor` |
| `enviar_automatico` | boolean | No (1/4) | `False` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#293 · Reversión de retención**: `POST {{base_url}}/reversiones`
  - Descripción / regla de negocio: Anula retenciones aceptadas. Solo tipo_documento 20 (retención) o 40 (percepción).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_generacion": "2026-04-20",
    "fecha_comunicacion": "2026-04-20",
    "detalles": [
        {
            "tipo_documento": "20",
            "serie": "R001",
            "correlativo": "1",
            "motivo": "Error en datos del proveedor"
        }
    ]
}
```

- **#294 · Reversión de percepción**: `POST {{base_url}}/reversiones`
  - Descripción / regla de negocio: Revierte (anula) un comprobante de percepción aceptado (RR).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_generacion": "2026-04-19",
    "detalles": [
        {
            "tipo_documento": "40",
            "serie": "P001",
            "correlativo": "1",
            "motivo": "Cliente solicita anulación"
        }
    ]
}
```

- **#295 · Reversión múltiple**: `POST {{base_url}}/reversiones`
  - Descripción / regla de negocio: Reversión que agrupa varios comprobantes en una sola operación.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_generacion": "2026-04-19",
    "detalles": [
        {
            "tipo_documento": "20",
            "serie": "R001",
            "correlativo": "5",
            "motivo": "Error monto"
        },
        {
            "tipo_documento": "40",
            "serie": "P001",
            "correlativo": "3",
            "motivo": "Cliente anuló compra"
        }
    ]
}
```

- **#296 · Reversión envío manual**: `POST {{base_url}}/reversiones`
  - Descripción / regla de negocio: Crea la RR en estado pendiente. Usar luego POST /anulaciones/{id}/enviar (la RR se almacena en la misma tabla que las RA).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_generacion": "2026-04-19",
    "detalles": [
        {
            "tipo_documento": "20",
            "serie": "R001",
            "correlativo": "1",
            "motivo": "Error datos"
        }
    ],
    "enviar_automatico": false
}
```


---

## `POST /v1/cotizaciones`

- **Carpeta(s) Postman:** 21. Cotizaciones (interno)
- **Solicitudes:** #297
- **Módulo del sistema:** Ventas › Cotizaciones
- **Decisión de uso:** NO USAR en el POS: cotizaciones locales (evita duplicidad y consumo de cupo “internal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** quotations (gestionadas en MySQL)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `fecha_emision` | string | Sí | p. ej. `2026-04-25` |
| `fecha_validez` | string | Sí | p. ej. `2026-05-25` |
| `tipo_moneda` | string | Sí | `PEN` |
| `cliente` | object | Sí |  |
| `cliente.tipo_doc` | string | Sí | `6` |
| `cliente.num_doc` | string | Sí | p. ej. `20512345678` |
| `cliente.razon_social` | string | Sí | p. ej. `CLIENTE PROSPECTO SAC` |
| `cliente.email` | string | Sí | p. ej. `compras@cliente.pe` |
| `items` | array | Sí |  |
| `items[].codigo` | string | Sí | p. ej. `P001` |
| `items[].descripcion` | string | Sí | p. ej. `Servicio de consultoría` |
| `items[].unidad` | string | Sí | `ZZ` |
| `items[].cantidad` | integer | Sí | p. ej. `1` |
| `items[].precio_unitario` | integer | Sí | p. ej. `1180` |
| `items[].tip_afe_igv` | string | Sí | `10` |
| `observacion` | string | Sí | p. ej. `Cotización válida por 30 días. Precios incluyen IGV.` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#297 · Crear cotización**: `POST {{base_url}}/cotizaciones`
  - Descripción / regla de negocio: Documento interno (NO se envía a SUNAT). Útil para preventa.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_emision": "2026-04-25",
    "fecha_validez": "2026-05-25",
    "tipo_moneda": "PEN",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "CLIENTE PROSPECTO SAC",
        "email": "compras@cliente.pe"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Servicio de consultoría",
            "unidad": "ZZ",
            "cantidad": 1,
            "precio_unitario": 1180,
            "tip_afe_igv": "10"
        }
    ],
    "observacion": "Cotización válida por 30 días. Precios incluyen IGV."
}
```


---

## `GET /v1/cotizaciones`

- **Carpeta(s) Postman:** 21. Cotizaciones (interno)
- **Solicitudes:** #298, #299
- **Módulo del sistema:** Ventas › Cotizaciones
- **Decisión de uso:** NO USAR en el POS: cotizaciones locales (evita duplicidad y consumo de cupo “internal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** quotations (gestionadas en MySQL)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#298 · Listar cotizaciones**: `GET {{base_url}}/cotizaciones?por_pagina=15`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `por_pagina=15`
- **#299 · Filtrar por estado**: `GET {{base_url}}/cotizaciones?estado=aceptada`
  - Descripción / regla de negocio: Listado con el filtro indicado aplicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `estado=aceptada`

---

## `GET /v1/cotizaciones/{id}`

- **Carpeta(s) Postman:** 21. Cotizaciones (interno)
- **Solicitudes:** #300
- **Módulo del sistema:** Ventas › Cotizaciones
- **Decisión de uso:** NO USAR en el POS: cotizaciones locales (evita duplicidad y consumo de cupo “internal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** quotations (gestionadas en MySQL)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#300 · Ver cotización por ID**: `GET {{base_url}}/cotizaciones/1`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `PUT /v1/cotizaciones/{id}`

- **Carpeta(s) Postman:** 21. Cotizaciones (interno)
- **Solicitudes:** #301
- **Módulo del sistema:** Ventas › Cotizaciones
- **Decisión de uso:** NO USAR en el POS: cotizaciones locales (evita duplicidad y consumo de cupo “internal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** quotations (gestionadas en MySQL)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `fecha_validez` | string | Sí | p. ej. `2026-06-19` |
| `observacion` | string | Sí | p. ej. `Validez extendida 30 días más` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#301 · Actualizar cotización**: `PUT {{base_url}}/cotizaciones/1`
  - Descripción / regla de negocio: Corrige los datos del comprobante (solo si no fue aceptado) para reenviarlo.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_validez": "2026-06-19",
    "observacion": "Validez extendida 30 días más"
}
```


---

## `PUT /v1/cotizaciones/{id}/estado`

- **Carpeta(s) Postman:** 21. Cotizaciones (interno)
- **Solicitudes:** #302
- **Módulo del sistema:** Ventas › Cotizaciones
- **Decisión de uso:** NO USAR en el POS: cotizaciones locales (evita duplicidad y consumo de cupo “internal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** quotations (gestionadas en MySQL)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `estado` | string | Sí | `aceptada` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#302 · Cambiar estado de cotización**: `PUT {{base_url}}/cotizaciones/1/estado`
  - Descripción / regla de negocio: Estados: borrador | enviada | aceptada | rechazada | vencida.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "estado": "aceptada"
}
```


---

## `GET /v1/cotizaciones/{id}/pdf`

- **Carpeta(s) Postman:** 21. Cotizaciones (interno)
- **Solicitudes:** #303
- **Módulo del sistema:** Ventas › Cotizaciones
- **Decisión de uso:** NO USAR en el POS: cotizaciones locales (evita duplicidad y consumo de cupo “internal”)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** quotations (gestionadas en MySQL)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#303 · Descargar PDF**: `GET {{base_url}}/cotizaciones/1/pdf?format=a4`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a4`

---

## `POST /v1/notas-venta`

- **Carpeta(s) Postman:** 22. Notas de Venta (interno)
- **Solicitudes:** #304
- **Módulo del sistema:** Ventas › Notas de venta (documento interno)
- **Decisión de uso:** NO USAR: la nota de venta es la venta local; consume cupo “internal” del plan
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** sales (tipo nota_venta) en MySQL

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `fecha_emision` | string | Sí | p. ej. `2026-04-19` |
| `tipo_moneda` | string | Sí | `PEN` |
| `forma_pago` | string | Sí | `Crédito` |
| `cliente` | object | Sí |  |
| `cliente.tipo_doc` | string | Sí | `6` |
| `cliente.num_doc` | string | Sí | p. ej. `20512345678` |
| `cliente.razon_social` | string | Sí | p. ej. `CLIENTE SAC` |
| `items` | array | Sí |  |
| `items[].codigo` | string | Sí | p. ej. `P001` |
| `items[].descripcion` | string | Sí | p. ej. `Producto interno` |
| `items[].unidad` | string | Sí | `NIU` |
| `items[].cantidad` | integer | Sí | p. ej. `5` |
| `items[].precio_unitario` | integer | Sí | p. ej. `50` |
| `items[].tip_afe_igv` | string | Sí | `10` |
| `observacion` | string | Sí | p. ej. `Nota de venta interna — pendiente facturación` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#304 · Crear nota de venta**: `POST {{base_url}}/notas-venta`
  - Descripción / regla de negocio: Documento interno para tracking de ventas. NO se envía a SUNAT.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "fecha_emision": "2026-04-19",
    "tipo_moneda": "PEN",
    "forma_pago": "Crédito",
    "cliente": {
        "tipo_doc": "6",
        "num_doc": "20512345678",
        "razon_social": "CLIENTE SAC"
    },
    "items": [
        {
            "codigo": "P001",
            "descripcion": "Producto interno",
            "unidad": "NIU",
            "cantidad": 5,
            "precio_unitario": 50,
            "tip_afe_igv": "10"
        }
    ],
    "observacion": "Nota de venta interna — pendiente facturación"
}
```


---

## `GET /v1/notas-venta`

- **Carpeta(s) Postman:** 22. Notas de Venta (interno)
- **Solicitudes:** #305
- **Módulo del sistema:** Ventas › Notas de venta (documento interno)
- **Decisión de uso:** NO USAR: la nota de venta es la venta local; consume cupo “internal” del plan
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** sales (tipo nota_venta) en MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#305 · Listar notas de venta**: `GET {{base_url}}/notas-venta?por_pagina=15`
  - Descripción / regla de negocio: Listado paginado con filtros opcionales (fechas, estado, serie, cliente, etc.).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `por_pagina=15`

---

## `GET /v1/notas-venta/{id}`

- **Carpeta(s) Postman:** 22. Notas de Venta (interno)
- **Solicitudes:** #306
- **Módulo del sistema:** Ventas › Notas de venta (documento interno)
- **Decisión de uso:** NO USAR: la nota de venta es la venta local; consume cupo “internal” del plan
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** sales (tipo nota_venta) en MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#306 · Ver nota de venta por ID**: `GET {{base_url}}/notas-venta/1`
  - Descripción / regla de negocio: Devuelve el detalle del registro por su ID interno.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `PUT /v1/notas-venta/{id}`

- **Carpeta(s) Postman:** 22. Notas de Venta (interno)
- **Solicitudes:** #307
- **Módulo del sistema:** Ventas › Notas de venta (documento interno)
- **Decisión de uso:** NO USAR: la nota de venta es la venta local; consume cupo “internal” del plan
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** sales (tipo nota_venta) en MySQL

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `observacion` | string | Sí | p. ej. `Actualizada — entregado` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#307 · Actualizar nota de venta**: `PUT {{base_url}}/notas-venta/1`
  - Descripción / regla de negocio: Corrige los datos del comprobante (solo si no fue aceptado) para reenviarlo.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "observacion": "Actualizada — entregado"
}
```


---

## `GET /v1/notas-venta/{id}/pdf`

- **Carpeta(s) Postman:** 22. Notas de Venta (interno)
- **Solicitudes:** #308
- **Módulo del sistema:** Ventas › Notas de venta (documento interno)
- **Decisión de uso:** NO USAR: la nota de venta es la venta local; consume cupo “internal” del plan
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** sales (tipo nota_venta) en MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#308 · Descargar PDF**: `GET {{base_url}}/notas-venta/1/pdf?format=a4`
  - Descripción / regla de negocio: Descarga la representación impresa (PDF) del comprobante en el formato indicado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `format=a4`

---

## `POST /v1/notas-venta/{id}/pagos`

- **Carpeta(s) Postman:** 22. Notas de Venta (interno)
- **Solicitudes:** #309
- **Módulo del sistema:** Ventas › Notas de venta (documento interno)
- **Decisión de uso:** NO USAR: la nota de venta es la venta local; consume cupo “internal” del plan
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** sales (tipo nota_venta) en MySQL

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `monto` | integer | Sí | p. ej. `295` |
| `fecha` | string | Sí | p. ej. `2026-04-19` |
| `metodo` | string | Sí | `transferencia` |
| `referencia` | string | Sí | p. ej. `OP-12345` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#309 · Registrar pago en nota de venta**: `POST {{base_url}}/notas-venta/1/pagos`
  - Descripción / regla de negocio: Registra un pago (total o parcial) para el control de cobranzas.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "monto": 295,
    "fecha": "2026-04-19",
    "metodo": "transferencia",
    "referencia": "OP-12345"
}
```


---

## `GET /v1/notas-venta/{id}/pagos`

- **Carpeta(s) Postman:** 22. Notas de Venta (interno)
- **Solicitudes:** #310
- **Módulo del sistema:** Ventas › Notas de venta (documento interno)
- **Decisión de uso:** NO USAR: la nota de venta es la venta local; consume cupo “internal” del plan
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** sales (tipo nota_venta) en MySQL

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#310 · Listar pagos de nota de venta**: `GET {{base_url}}/notas-venta/1/pagos`
  - Descripción / regla de negocio: Lista los pagos registrados del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `DELETE /v1/notas-venta/{id}/pagos/{id}`

- **Carpeta(s) Postman:** 22. Notas de Venta (interno)
- **Solicitudes:** #311
- **Módulo del sistema:** Ventas › Cobranzas (sincronización de pagos)
- **Decisión de uso:** OPCIONAL: pagos y caja se gestionan en MySQL; sincronizar solo si se usa el panel de cobranzas de la API
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`, `id`
- **Dependencias:** Documento existente en la API.
- **Datos a guardar en MySQL:** payments.api_payment_id (si se sincroniza)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#311 · Eliminar pago**: `DELETE {{base_url}}/notas-venta/1/pagos/1`
  - Descripción / regla de negocio: Elimina un pago registrado del comprobante.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/catalogos/ubigeo/regiones`

- **Carpeta(s) Postman:** 23. Catálogos: productos y ubigeo
- **Solicitudes:** #312
- **Módulo del sistema:** Catálogos › Ubigeo (selectores de dirección)
- **Decisión de uso:** ADOPTAR (sincronización a tabla local)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** ubigeos (tabla local precargada/sincronizada)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#312 · Ubigeo — Regiones (25 departamentos)**: `GET {{base_url}}/catalogos/ubigeo/regiones`
  - Descripción / regla de negocio: Lista los 25 departamentos/regiones del Perú.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Body: `(vacío)`

---

## `GET /v1/catalogos/ubigeo/provincias`

- **Carpeta(s) Postman:** 23. Catálogos: productos y ubigeo
- **Solicitudes:** #313
- **Módulo del sistema:** Catálogos › Ubigeo (selectores de dirección)
- **Decisión de uso:** ADOPTAR (sincronización a tabla local)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** ubigeos (tabla local precargada/sincronizada)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#313 · Ubigeo — Provincias por región**: `GET {{base_url}}/catalogos/ubigeo/provincias?region_id=15`
  - Descripción / regla de negocio: Lista las provincias de una región.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Query: `region_id=15`
  - Body: `(vacío)`

---

## `GET /v1/catalogos/ubigeo/distritos`

- **Carpeta(s) Postman:** 23. Catálogos: productos y ubigeo
- **Solicitudes:** #314
- **Módulo del sistema:** Catálogos › Ubigeo (selectores de dirección)
- **Decisión de uso:** ADOPTAR (sincronización a tabla local)
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** ubigeos (tabla local precargada/sincronizada)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#314 · Ubigeo — Distritos por provincia**: `GET {{base_url}}/catalogos/ubigeo/distritos?provincia_id=1501`
  - Descripción / regla de negocio: Lista los distritos de una provincia.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Query: `provincia_id=1501`
  - Body: `(vacío)`

---

## `GET /v1/catalogos/producto-sunat`

- **Carpeta(s) Postman:** 23. Catálogos: productos y ubigeo
- **Solicitudes:** #315, #316
- **Módulo del sistema:** Productos › Código de producto SUNAT (cat. 25)
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** products.sunat_product_code (+ caché sunat_product_codes)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#315 · Búsqueda por texto**: `GET {{base_url}}/catalogos/producto-sunat?q=ropa`
  - Descripción / regla de negocio: Busca ubigeos por texto (departamento/provincia/distrito).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Query: `q=ropa`
  - Body: `(vacío)`
- **#316 · Búsqueda por código**: `GET {{base_url}}/catalogos/producto-sunat?q=4321`
  - Descripción / regla de negocio: Obtiene el ubigeo por su código de 6 dígitos.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Query: `q=4321`
  - Body: `(vacío)`

---

## `GET /v1/catalogos/producto-sunat/{codigo}`

- **Carpeta(s) Postman:** 23. Catálogos: productos y ubigeo
- **Solicitudes:** #317
- **Módulo del sistema:** Productos › Código de producto SUNAT (cat. 25)
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `codigo`
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** products.sunat_product_code (+ caché sunat_product_codes)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#317 · Validar/detalle con jerarquía completa**: `GET {{base_url}}/catalogos/producto-sunat/78181500`
  - Descripción / regla de negocio: Valida un ubigeo y devuelve su jerarquía completa.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Body: `(vacío)`

---

## `GET /v1/catalogos/producto-sunat/segmentos`

- **Carpeta(s) Postman:** 23. Catálogos: productos y ubigeo
- **Solicitudes:** #318
- **Módulo del sistema:** Productos › Código de producto SUNAT (cat. 25)
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** products.sunat_product_code (+ caché sunat_product_codes)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#318 · 56 segmentos**: `GET {{base_url}}/catalogos/producto-sunat/segmentos`
  - Descripción / regla de negocio: Lista los 56 segmentos del catálogo de productos SUNAT (cat. 25).
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Body: `(vacío)`

---

## `GET /v1/catalogos/producto-sunat/familias`

- **Carpeta(s) Postman:** 23. Catálogos: productos y ubigeo
- **Solicitudes:** #319
- **Módulo del sistema:** Productos › Código de producto SUNAT (cat. 25)
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** products.sunat_product_code (+ caché sunat_product_codes)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#319 · Familias del segmento**: `GET {{base_url}}/catalogos/producto-sunat/familias?segmento=78`
  - Descripción / regla de negocio: Lista las familias de un segmento de productos.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Query: `segmento=78`
  - Body: `(vacío)`

---

## `GET /v1/catalogos/producto-sunat/clases`

- **Carpeta(s) Postman:** 23. Catálogos: productos y ubigeo
- **Solicitudes:** #320
- **Módulo del sistema:** Productos › Código de producto SUNAT (cat. 25)
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** products.sunat_product_code (+ caché sunat_product_codes)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#320 · Clases de la familia**: `GET {{base_url}}/catalogos/producto-sunat/clases?familia=7818`
  - Descripción / regla de negocio: Lista las clases de una familia de productos.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Query: `familia=7818`
  - Body: `(vacío)`

---

## `GET /v1/catalogos/producto-sunat/productos`

- **Carpeta(s) Postman:** 23. Catálogos: productos y ubigeo
- **Solicitudes:** #321
- **Módulo del sistema:** Productos › Código de producto SUNAT (cat. 25)
- **Decisión de uso:** ADOPTAR
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Credenciales válidas.
- **Datos a guardar en MySQL:** products.sunat_product_code (+ caché sunat_product_codes)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#321 · Productos de la clase**: `GET {{base_url}}/catalogos/producto-sunat/productos?clase=781815`
  - Descripción / regla de negocio: Lista los productos/ítems de una clase.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Query: `clase=781815`
  - Body: `(vacío)`

---

## `POST /v1/liquidaciones-compra`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #322
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `L001` |
| `fecha_emision` | string | Sí | p. ej. `2026-10-27` |
| `tipo_operacion` | string | Sí | `0501` |
| `vendedor` | object | Sí |  |
| `vendedor.tipo_doc` | string | Sí | `1` |
| `vendedor.num_doc` | string | Sí | p. ej. `12345678` |
| `vendedor.nombre` | string | Sí | p. ej. `JUAN PEREZ AGRICULTOR` |
| `vendedor.direccion` | string | Sí | p. ej. `CASERIO LOS ANGELES S/N` |
| `vendedor.ubigeo` | string | Sí | p. ej. `150101` |
| `vendedor.tipo_domicilio` | string | Sí | `01` |
| `lugar` | object | Sí |  |
| `lugar.direccion` | string | Sí | p. ej. `AV. ACOPIO 500, LIMA` |
| `lugar.ubigeo` | string | Sí | p. ej. `150101` |
| `lugar.tipo` | string | Sí | `01` |
| `items` | array | Sí |  |
| `items[].descripcion` | string | Sí | p. ej. `Cafe pergamino seco` |
| `items[].cantidad` | integer | Sí | p. ej. `100` |
| `items[].valor_unitario` | integer | Sí | p. ej. `10` |
| `items[].unidad` | string | Sí | `KGM` |
| `items[].cod_producto_sunat` | string | Sí | p. ej. `10101500` |
| `items[].tip_afe_igv` | string | Sí | `10` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#322 · Crear liquidación de compra**: `POST {{base_url}}/liquidaciones-compra`
  - Descripción / regla de negocio: Emite una liquidación de compra (tipo 04). El vendedor es persona natural sin RUC (DNI/CE). enviar_automatico=false la deja pendiente. Serie L___. Retiene IGV y renta.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
  "serie": "L001",
  "fecha_emision": "2026-10-27",
  "tipo_operacion": "0501",
  "vendedor": {
    "tipo_doc": "1",
    "num_doc": "12345678",
    "nombre": "JUAN PEREZ AGRICULTOR",
    "direccion": "CASERIO LOS ANGELES S/N",
    "ubigeo": "150101",
    "tipo_domicilio": "01"
  },
  "lugar": { "direccion": "AV. ACOPIO 500, LIMA", "ubigeo": "150101", "tipo": "01" },
  "items": [
    { "descripcion": "Cafe pergamino seco", "cantidad": 100, "valor_unitario": 10, "unidad": "KGM", "cod_producto_sunat": "10101500", "tip_afe_igv": "10" }
  ]
}
```


---

## `GET /v1/liquidaciones-compra`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #323
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#323 · Listar liquidaciones**: `GET {{base_url}}/liquidaciones-compra?sunat_status=aceptado&fecha_desde=2026-10-01&fecha_hasta=2026-10-31`
  - Descripción / regla de negocio: Lista con filtros: sunat_status, fecha_desde, fecha_hasta, serie, vendedor_num_doc, por_pagina.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `sunat_status=aceptado`, `fecha_desde=2026-10-01`, `fecha_hasta=2026-10-31`

---

## `GET /v1/liquidaciones-compra/{id}`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #324
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#324 · Ver liquidación**: `GET {{base_url}}/liquidaciones-compra/1`
  - Descripción / regla de negocio: Detalle con estado SUNAT e ítems.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/liquidaciones-compra/{id}/enviar`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #325
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#325 · Enviar a SUNAT**: `POST {{base_url}}/liquidaciones-compra/1/enviar`
  - Descripción / regla de negocio: Envía a SUNAT una liquidación creada con enviar_automatico=false.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/liquidaciones-compra/{id}/reenviar`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #326
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#326 · Reenviar a SUNAT**: `POST {{base_url}}/liquidaciones-compra/1/reenviar`
  - Descripción / regla de negocio: Reenvía una liquidación pendiente o rechazada.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/liquidaciones-compra/{id}/xml`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #327
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#327 · Descargar XML**: `GET {{base_url}}/liquidaciones-compra/1/xml`
  - Descripción / regla de negocio: XML SelfBilledInvoice firmado.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/liquidaciones-compra/{id}/cdr`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #328
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#328 · Descargar CDR**: `GET {{base_url}}/liquidaciones-compra/1/cdr`
  - Descripción / regla de negocio: CDR de SUNAT (ZIP).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /v1/liquidaciones-compra/{id}/pdf`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #329
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#329 · Descargar PDF**: `GET {{base_url}}/liquidaciones-compra/1/pdf?formato=a4`
  - Descripción / regla de negocio: Representación impresa (a4, a5, ticket-80, ticket-58).
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `formato=a4`

---

## `POST /v1/liquidaciones-compra/{id}/pagos`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #330
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `metodo` | string | Sí | `efectivo` |
| `monto` | integer | Sí | p. ej. `500` |
| `referencia` | string | Sí | p. ej. `OP-001` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#330 · Registrar pago al vendedor**: `POST {{base_url}}/liquidaciones-compra/1/pagos`
  - Descripción / regla de negocio: Registra un pago al vendedor.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "metodo": "efectivo",
    "monto": 500,
    "referencia": "OP-001"
}
```


---

## `GET /v1/liquidaciones-compra/{id}/pagos`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #331
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#331 · Listar pagos**: `GET {{base_url}}/liquidaciones-compra/1/pagos`
  - Descripción / regla de negocio: Pagos registrados y estado de pago.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `DELETE /v1/liquidaciones-compra/{id}/pagos/{id}`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #332
- **Módulo del sistema:** Ventas › Cobranzas (sincronización de pagos)
- **Decisión de uso:** OPCIONAL: pagos y caja se gestionan en MySQL; sincronizar solo si se usa el panel de cobranzas de la API
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`, `id`
- **Dependencias:** Documento existente en la API.
- **Datos a guardar en MySQL:** payments.api_payment_id (si se sincroniza)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#332 · Eliminar pago**: `DELETE {{base_url}}/liquidaciones-compra/1/pagos/1`
  - Descripción / regla de negocio: Elimina un pago y recalcula el estado de pago.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /v1/liquidaciones-compra/{id}/reversion`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #333
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `causal` | string | Sí | `producto` |
| `motivo` | string | Sí | p. ej. `Error en la descripcion del bien adquirido` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#333 · Revertir (RR)**: `POST {{base_url}}/liquidaciones-compra/1/reversion`
  - Descripción / regla de negocio: Revierte una liquidación aceptada vía Resumen de reversiones (RR). causal: vendedor_nombre|vendedor_documento|producto. Requiere CDR aceptado, sin pagos, dentro del 5.º día.
  - Headers: `Accept`, `Content-Type`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
    "causal": "producto",
    "motivo": "Error en la descripcion del bien adquirido"
}
```


---

## `GET /v1/liquidaciones-compra/reporte-retenciones`

- **Carpeta(s) Postman:** 24. Liquidaciones de Compra (Tipo 04)
- **Solicitudes:** #334
- **Módulo del sistema:** Compras › Liquidaciones de compra (tipo 04)
- **Decisión de uso:** FUERA DE ALCANCE inicial
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** Serie L activa.
- **Datos a guardar en MySQL:** — (módulo futuro)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#334 · Reporte de retenciones (periodo)**: `GET {{base_url}}/liquidaciones-compra/reporte-retenciones?periodo=2026-10`
  - Descripción / regla de negocio: IGV y renta retenidos del periodo (AAAA-MM) para el Formulario 617.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Query: `periodo=2026-10`

---

## `POST /sunat/facturas`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #335
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `F001` |
| `fecha_emision` | string | Sí | p. ej. `2026-04-19` |
| `tipo_operacion` | string | Sí | `0101` |
| `tipo_moneda` | string | Sí | `PEN` |
| `cliente` | object | Sí |  |
| `cliente.tipo_doc` | string | Sí | `6` |
| `cliente.num_doc` | string | Sí | p. ej. `20100000001` |
| `cliente.razon_social` | string | Sí | p. ej. `EMPRESA SAC` |
| `items` | array | Sí |  |
| `items[].descripcion` | string | Sí | p. ej. `Producto` |
| `items[].cantidad` | integer | Sí | p. ej. `1` |
| `items[].precio_unitario` | number (decimal) | Sí | p. ej. `118.0` |
| `items[].tip_afe_igv` | string | Sí | `10` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#335 · Emitir factura (alias)**: `POST {{base_api}}/sunat/facturas`
  - Descripción / regla de negocio: Alias de POST /v1/facturas vía /api/sunat. Mismas credenciales. Lleva el stack de idempotencia, licencia y cupo.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
  "serie": "F001",
  "fecha_emision": "2026-04-19",
  "tipo_operacion": "0101",
  "tipo_moneda": "PEN",
  "cliente": { "tipo_doc": "6", "num_doc": "20100000001", "razon_social": "EMPRESA SAC" },
  "items": [ { "descripcion": "Producto", "cantidad": 1, "precio_unitario": 118.00, "tip_afe_igv": "10" } ]
}
```


---

## `GET /sunat/facturas`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #336
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#336 · Listar facturas (alias)**: `GET {{base_api}}/sunat/facturas`
  - Descripción / regla de negocio: Alias de GET /v1/facturas.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /sunat/facturas/{id}/xml`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #337
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#337 · Descargar XML de factura (alias)**: `GET {{base_api}}/sunat/facturas/{{id_factura}}/xml`
  - Descripción / regla de negocio: Alias de GET /v1/facturas/{id}/xml.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /sunat/facturas/{id}/pdf`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #338
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#338 · Descargar PDF de factura (alias)**: `GET {{base_api}}/sunat/facturas/{{id_factura}}/pdf`
  - Descripción / regla de negocio: Alias de GET /v1/facturas/{id}/pdf.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /sunat/facturas/{id}/anular`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #339
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `motivo` | string | Sí | p. ej. `Error en la operación` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#339 · Anular factura (alias)**: `POST {{base_api}}/sunat/facturas/{{id_anular}}/anular`
  - Descripción / regla de negocio: Alias de anulación de factura vía /api/sunat.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
  "motivo": "Error en la operación"
}
```


---

## `POST /sunat/boletas`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #340
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `serie` | string | Sí | `F001` |
| `fecha_emision` | string | Sí | p. ej. `2026-04-19` |
| `tipo_operacion` | string | Sí | `0101` |
| `tipo_moneda` | string | Sí | `PEN` |
| `cliente` | object | Sí |  |
| `cliente.tipo_doc` | string | Sí | `6` |
| `cliente.num_doc` | string | Sí | p. ej. `20100000001` |
| `cliente.razon_social` | string | Sí | p. ej. `EMPRESA SAC` |
| `items` | array | Sí |  |
| `items[].descripcion` | string | Sí | p. ej. `Producto` |
| `items[].cantidad` | integer | Sí | p. ej. `1` |
| `items[].precio_unitario` | number (decimal) | Sí | p. ej. `118.0` |
| `items[].tip_afe_igv` | string | Sí | `10` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#340 · Emitir boleta (alias)**: `POST {{base_api}}/sunat/boletas`
  - Descripción / regla de negocio: Alias de POST /v1/boletas vía /api/sunat.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
  "serie": "F001",
  "fecha_emision": "2026-04-19",
  "tipo_operacion": "0101",
  "tipo_moneda": "PEN",
  "cliente": { "tipo_doc": "6", "num_doc": "20100000001", "razon_social": "EMPRESA SAC" },
  "items": [ { "descripcion": "Producto", "cantidad": 1, "precio_unitario": 118.00, "tip_afe_igv": "10" } ]
}
```


---

## `GET /sunat/boletas`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #341
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#341 · Listar boletas (alias)**: `GET {{base_api}}/sunat/boletas`
  - Descripción / regla de negocio: Alias de GET /v1/boletas.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /sunat/boletas/{id}/xml`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #342
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#342 · Descargar XML de boleta (alias)**: `GET {{base_api}}/sunat/boletas/{{id_boleta}}/xml`
  - Descripción / regla de negocio: Alias de GET /v1/boletas/{id}/xml.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `GET /sunat/boletas/{id}/pdf`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #343
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Nota:** según la descripción, la respuesta es binaria (XML, ZIP o PDF). Con `Accept: application/json` los errores llegan en JSON.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#343 · Descargar PDF de boleta (alias)**: `GET {{base_api}}/sunat/boletas/{{id_boleta}}/pdf`
  - Descripción / regla de negocio: Alias de GET /v1/boletas/{id}/pdf.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /sunat/boletas/{id}/anular`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #344
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** `id`
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `motivo` | string | Sí | p. ej. `Error en la operación` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#344 · Anular boleta (alias)**: `POST {{base_api}}/sunat/boletas/{{id_anular}}/anular`
  - Descripción / regla de negocio: Alias de anulación de boleta vía /api/sunat.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
  "motivo": "Error en la operación"
}
```


---

## `GET /sunat/configuracion`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #345
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#345 · Obtener configuración (alias)**: `GET {{base_api}}/sunat/configuracion`
  - Descripción / regla de negocio: Alias de consulta de configuración de la empresa.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /sunat/configuracion`

- **Carpeta(s) Postman:** 25. Alias /sunat (compatibilidad)
- **Solicitudes:** #346
- **Módulo del sistema:** — Alias de compatibilidad
- **Decisión de uso:** NO USAR: duplican /api/v1
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Estructura del body (consolidada de todos los ejemplos):**

| Campo | Tipo | Obligatorio (inferido) | Valores observados |
|---|---|---|---|
| `environment` | string | Sí | p. ej. `beta` |

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#346 · Actualizar configuración (alias)**: `POST {{base_api}}/sunat/configuracion`
  - Descripción / regla de negocio: Alias de actualización de configuración de la empresa.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Ejemplo de solicitud:

```json
{
  "environment": "beta"
}
```


---

## `GET /health`

- **Carpeta(s) Postman:** 26. Internas / diagnóstico (no para clientes)
- **Solicitudes:** #347
- **Módulo del sistema:** Monitoreo › Salud de la API
- **Decisión de uso:** ADOPTAR
- **Autenticación:** pública (sin credenciales)
- **Parámetros de ruta:** ninguno
- **Dependencias:** Ninguna (público).
- **Datos a guardar en MySQL:** api_connection_logs (cambios de estado)

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#347 · Health (estado de la API)**: `GET {{base_api}}/health`
  - Descripción / regla de negocio: Healthcheck de la API (monitoreo). No requiere credenciales.
  - Headers: ninguna

---

## `GET /debug/lookup`

- **Carpeta(s) Postman:** 26. Internas / diagnóstico (no para clientes)
- **Solicitudes:** #348
- **Módulo del sistema:** — Interno del proveedor
- **Decisión de uso:** PROHIBIDO: no forma parte de la API pública
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#348 · Debug — lookup (diagnóstico)**: `GET {{base_api}}/debug/lookup`
  - Descripción / regla de negocio: Endpoint de diagnóstico interno. No forma parte de la API pública.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`

---

## `POST /bridge/auth`

- **Carpeta(s) Postman:** 26. Internas / diagnóstico (no para clientes)
- **Solicitudes:** #349
- **Módulo del sistema:** — Interno del proveedor
- **Decisión de uso:** PROHIBIDO: no forma parte de la API pública
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#349 · Bridge — auth (INTERNO)**: `POST {{base_api}}/bridge/auth`
  - Descripción / regla de negocio: ⚠️ INTERNO (server-to-server del panel/licencias). No usar desde un cliente de la API.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Body: `{}`

---

## `POST /bridge/provision`

- **Carpeta(s) Postman:** 26. Internas / diagnóstico (no para clientes)
- **Solicitudes:** #350
- **Módulo del sistema:** — Interno del proveedor
- **Decisión de uso:** PROHIBIDO: no forma parte de la API pública
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#350 · Bridge — provision (INTERNO)**: `POST {{base_api}}/bridge/provision`
  - Descripción / regla de negocio: ⚠️ INTERNO: aprovisiona una empresa/tenant desde el panel. No usar desde un cliente.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
  - Body: `{}`

---

## `DELETE /bridge/tenant`

- **Carpeta(s) Postman:** 26. Internas / diagnóstico (no para clientes)
- **Solicitudes:** #351
- **Módulo del sistema:** — Interno del proveedor
- **Decisión de uso:** PROHIBIDO: no forma parte de la API pública
- **Autenticación:** `X-Api-Key` + `X-Api-Secret`
- **Parámetros de ruta:** ninguno
- **Dependencias:** —
- **Datos a guardar en MySQL:** —

**Respuesta exitosa:** la colección no trae ejemplo. Se espera el envelope estándar `{estado:"exito", mensaje, datos, meta?}`. El contenido de `datos` se capturará en la Fase 1 (pruebas en beta) y quedará como *fixture* de pruebas.

**Errores y códigos HTTP:** 401 por credenciales (verificado); 422 de validación con `errores` (envelope documentado); errores de regla de negocio en `mensaje`. El resto, por confirmar.

**Solicitudes de la colección:**

- **#351 · Bridge — delete tenant (INTERNO, DESTRUCTIVO)**: `DELETE {{base_api}}/bridge/tenant`
  - Descripción / regla de negocio: ⚠️ INTERNO y DESTRUCTIVO: elimina un tenant. No ejecutar desde la colección.
  - Headers: `Accept`, `X-Api-Key`, `X-Api-Secret`
