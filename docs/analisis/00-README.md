# Sistema Integral de Ventas con Facturación Electrónica SUNAT — Análisis y plan

**Etapa:** análisis y planificación (todavía sin código). **Fecha:** 13/11/2026.
**Fuente analizada:** `API FACTURACION SUNAT PERU ✅✅✅✅✅.postman_collection.json` (sin modificar).

## Resumen ejecutivo

- La colección tiene **351 solicitudes** (228 rutas únicas) en 26 carpetas. Se analizaron **todas**: inventario completo en [01](01-inventario-endpoints.md) y ficha por ruta en [02](02-analisis-endpoints.md).
- La API (**API SUNAT PRO**, `https://sunat.kodevo.es/api/v1`) autentica por empresa con `X-Api-Key` + `X-Api-Secret`. Ella **genera y firma el XML, lo envía a SUNAT, guarda el CDR y genera el PDF**; además administra **sucursales (CRUD completo), series y correlativos**. El sistema de ventas no toca el certificado ni habla con SUNAT.
- **Lo que hay que construir en el sistema:** usuarios y permisos, productos, inventario y kardex, caja, POS con pagos mixtos y crédito, dashboard comercial, reportes internos, y la capa de integración con cola, idempotencia y reconciliación.
- **Hallazgo crítico:** ninguna solicitud trae ejemplos de respuesta, y la documentación que cita la colección (`documentacion/*.md`) no se entregó. El formato general (`estado`, `mensaje`, `datos`, `meta`, `errores`) y los errores 401 se **verificaron en vivo** con llamadas de solo lectura, pero la estructura de `datos` de cada endpoint es desconocida. Por eso el plan empieza con una **Fase 1 de verificación en beta** (11 §3).
- **Riesgo principal:** duplicar comprobantes ante un timeout. La colección menciona un «stack de idempotencia» sin documentarlo. Se proponen tres modos de numeración e idempotencia, a decidir con pruebas (05 §4).
- **Configuración 100 % desde la UI:** credenciales cifradas por empresa, validación con `GET /empresa`, sincronización con diferencias y confirmación, y consumo automático mediante `BillingContext`. Nada se configura en `.env` por cliente.
- La colección tiene 19 inconsistencias y 13 vacíos documentados ([03 §5](03-funcionalidades-api.md)).

## Índice de entregables

| # | Entregable | Documento |
|---|---|---|
| 1 | Resumen ejecutivo | este archivo |
| 2 | Inventario completo de endpoints | [01-inventario-endpoints.md](01-inventario-endpoints.md) |
| 3 | Análisis individual de cada endpoint | [02-analisis-endpoints.md](02-analisis-endpoints.md) |
| 4 | Mapa de funcionalidades de la API | [03-funcionalidades-api.md](03-funcionalidades-api.md) §2 |
| 5 | Funcionalidades disponibles y faltantes | [03](03-funcionalidades-api.md) §2, §3 y §5 |
| 6 | Diseño funcional del sistema | [04-diseno-funcional.md](04-diseno-funcional.md) |
| 7 | Arquitectura técnica | [06-arquitectura.md](06-arquitectura.md) |
| 8 | Estructura de carpetas | [06](06-arquitectura.md) §3 |
| 9 | Diseño de base de datos MySQL | [07-base-de-datos.md](07-base-de-datos.md) |
| 10 | Diagrama entidad-relación | [07](07-base-de-datos.md) §7 |
| 11 | Diagramas de arquitectura | [06](06-arquitectura.md) §2 y §5, [04](04-diseno-funcional.md) |
| 12 | Diagramas de flujos de negocio | [08-flujos-negocio.md](08-flujos-negocio.md), [05](05-modulo-configuracion-api.md) §5, [03](03-funcionalidades-api.md) §4 |
| 13 | Matriz de trazabilidad | [10-matriz-trazabilidad.md](10-matriz-trazabilidad.md) |
| 14 | Diseño del módulo de configuración API | [05-modulo-configuracion-api.md](05-modulo-configuracion-api.md) |
| 15 | Flujo de registro y sincronización de empresa | [05](05-modulo-configuracion-api.md) §5, §9; [08](08-flujos-negocio.md) F1–F5 |
| 16 | Flujo de sucursales y establecimientos | [08](08-flujos-negocio.md) F6, F8 |
| 17 | Flujo de series y correlativos | [05](05-modulo-configuracion-api.md) §4; [08](08-flujos-negocio.md) F7, F9 |
| 18 | Inventario de componentes shadcn/ui | [06](06-arquitectura.md) §6.1 |
| 19 | Diseño de pantallas | [09-pantallas-ui.md](09-pantallas-ui.md) |
| 20 | Plan de implementación por fases | [12-plan-implementacion.md](12-plan-implementacion.md) |
| 21 | Estrategia de seguridad | [11-seguridad-pruebas-riesgos.md](11-seguridad-pruebas-riesgos.md) §1–§2 |
| 22 | Estrategia de pruebas | [11](11-seguridad-pruebas-riesgos.md) §3 |
| 23 | Riesgos técnicos | [11](11-seguridad-pruebas-riesgos.md) §4 |
| 24 | Recomendaciones | [12](12-plan-implementacion.md) §Recomendaciones |
| 25 | Orden recomendado de desarrollo | [12](12-plan-implementacion.md) §Orden |

## Decisiones que necesitan confirmación del usuario

1. **Modo de numeración / idempotencia** (A, B o C): depende de las pruebas P-IDEM-1 y P-CORR-1 en beta.
2. **Envío de boletas:** individual (por defecto) o por resumen diario.
3. **Alcance del MVP:** se propone dejar fuera GRT, SIRE, retenciones, percepciones, liquidaciones, emisión masiva, detracción e ISC.
4. **Documentación del proveedor:** entregar `documentacion/*.md` y, si es posible, documentar el webhook y la cabecera de idempotencia.

## Cómo se generaron 01 y 02

Con un script de solo lectura sobre el JSON de la colección (recorrido recursivo de carpetas, normalización de rutas, consolidación de los campos de cada body por ruta y conteos), para garantizar que no se omitiera ninguna solicitud. La clasificación por módulo y la decisión de uso son criterio de análisis y están explicadas en 03 y 10.
