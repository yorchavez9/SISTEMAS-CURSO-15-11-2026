# 10 · Matriz de trazabilidad

Corresponde a la sección 13 y al entregable 13. Relaciona cada funcionalidad del sistema con el endpoint real de la colección (`#N`), la tabla, el servicio, la pantalla y los componentes de UI. Las rutas de la API marcadas como no usadas, diferidas o fuera de alcance aparecen al final para que la cobertura sea completa.

## 1. Configuración (prioridad máxima)

| Módulo | Funcionalidad | Endpoint (#) | Método | Tabla MySQL | Servicio Laravel | Pantalla React | Componente UI |
|---|---|---|---|---|---|---|---|
| Configuración | **Validación de credenciales** | `/empresa` (#3) | GET | api_integrations, api_connection_logs | IntegrationCredentialService | settings/integration | Card, Input, Button, Badge, Alert |
| Configuración | Probar conexión | `/api/health` (#347), `/sunat/estado` (#199) | GET | api_connection_logs | ConnectionStatusService | settings/status | Card, Badge |
| Configuración | Ver key actual | `/empresa/credenciales` (#8) | GET | api_integrations | IntegrationCredentialService | settings/integration | Input (solo lectura, enmascarado) |
| Configuración | Regenerar credenciales | `/empresa/credenciales/regenerar` (#9) | POST | api_integrations, activity_log | IntegrationCredentialService | settings/integration | AlertDialog |
| Configuración | Recuperar credenciales | `/credenciales/recuperar` (#11), `/verificar` (#12) | POST | api_integrations | IntegrationCredentialService | settings/integration | Dialog (2 pasos) |
| Configuración | Alta en la API (opcional) | `/planes` (#2), `/registro` (#1) | GET/POST | companies, api_integrations, certificates | CompanyConfigurationService | settings/integration (asistente) | Dialog, Input file, Progress |
| Configuración | **Consulta de empresa** | `/empresa` (#3, #38) | GET | api_sync_logs, api_sync_changes | ConfigurationSyncService | settings/company, settings/sync | Table, Badge, Skeleton |
| Configuración | **Sincronización de empresa** | `/empresa` (#3) → local; `/empresa` (#5) → API | GET/PUT | companies, company_settings | ConfigurationSyncService, CompanyConfigurationService | settings/sync | Checkbox, Accordion, AlertDialog |
| Configuración | Régimen tributario | `/empresa` (#33–#37) | PUT | company_settings | CompanyConfigurationService | settings/company | Select, AlertDialog |
| Configuración | Logo | `/empresa/logo` (#6) | POST | companies | CompanyConfigurationService | settings/company | Input file, Avatar |
| Configuración | Certificado | `/empresa/certificado` (#7) | POST | certificates | CertificateService | settings/certificates | Input file, Input password, Progress |
| Configuración | **Consulta de sucursales** | `/sucursales` (#15), `/sucursales/{id}` (#16) | GET | establishments | EstablishmentService | settings/establishments | Table, Badge |
| Configuración | **Sincronización de sucursales** | `/sucursales` (#15) + `POST` (#13, #14) / `PUT` (#17) / `DELETE` (#18) | GET/POST/PUT/DELETE | establishments, api_sync_changes | ConfigurationSyncService, EstablishmentService | settings/sync, settings/establishments | Table, Checkbox, Dialog, Combobox |
| Configuración | Sucursal predeterminada | — (local) | — | companies.default_establishment_id, establishments.is_default | EstablishmentService | settings/establishments | DropdownMenu, Badge |
| Configuración | **Consulta de series** | `/series` (#20), `/series/{id}` (#21) | GET | document_series | DocumentSeriesService | settings/series | Table, Badge |
| Configuración | **Sincronización de series** | `/series` (#20) + `POST /series` (#19), `/series/init-defaults` (#23), `PUT` (#22), `DELETE` (#24) | GET/POST/PUT/DELETE | document_series, api_sync_changes | ConfigurationSyncService, DocumentSeriesService | settings/sync, settings/series | Table, Dialog, Switch |
| Configuración | Serie predeterminada y correlativos | — (local) + `correlativo` en la emisión | — | document_series.is_default, last_number | DocumentNumberingService | settings/series | Switch, Tooltip |
| Configuración | Plan y uso | `/suscripcion` (#39), `/suscripcion/uso` (#45), `/planes` (#2) | GET | company_settings.plan_snapshot | SubscriptionService | settings/status | Progress, Card |
| Configuración | Ubigeo | `/catalogos/ubigeo/regiones`, `/provincias`, `/distritos` (#312–#314) | GET | ubigeos | CatalogSyncService | (combobox) | Combobox |

## 2. Operación

| Módulo | Funcionalidad | Endpoint (#) | Método | Tabla MySQL | Servicio Laravel | Pantalla React | Componente UI |
|---|---|---|---|---|---|---|---|
| Clientes | Consulta DNI/RUC | `/buscar-documento` (#32) | GET | customers, customer_lookups | DocumentLookupService | customers/*, pos | Dialog, Input, Alert |
| Clientes | CRUD | — (local) | — | customers, customer_addresses | CustomerService | customers/* | Data Table, Form |
| Productos | Código SUNAT cat. 25 | `/catalogos/producto-sunat` (#315, #316), `/{codigo}` (#317), `/segmentos`, `/familias`, `/clases`, `/productos` (#318–#321) | GET | products.sunat_product_code | SunatCatalogService | products/form | Combobox, Command |
| Productos / Inventario | CRUD, stock, kardex | — (local) | — | products, product_stocks, stock_movements | ProductService, InventoryService | products/*, inventory/* | Data Table, Form |
| Caja | Apertura, movimientos, cierre | — (local) | — | cash_sessions, cash_movements, cash_counts | CashRegisterService | cash/* | Dialog, Card, Table |
| Ventas | Registrar venta | — (local) → emisión | — | sales, sale_items, payments, sale_installments | SalesService, SaleCalculator | pos | Command, Dialog, ToggleGroup |
| Facturación | Emitir factura | `/facturas` (#46–#65) | POST | electronic_documents, electronic_document_items, electronic_document_installments | ElectronicDocumentService, InvoicePayloadBuilder | pos, billing/show | Badge, Sonner |
| Facturación | Emitir boleta | `/boletas` (#85–#92) | POST | Ídem | ElectronicDocumentService, ReceiptPayloadBuilder | pos | Ídem |
| Facturación | Envío manual | `/{facturas\|boletas\|notas-credito\|notas-debito\|guias-remision}/{id}/enviar` (#66, #102, #113, #127, #162, #184–#188) | POST | electronic_documents, document_logs | SunatDispatchService | billing/show | Button |
| Facturación | Consultar estado | `/facturas/{id}` (#74), `/boletas/{id}` (#95), `/notas-credito/{id}` (#117), `/notas-debito/{id}` (#130), `/guias-remision/{id}` (#178) | GET | electronic_documents, document_responses | DocumentStatusService | billing/show | Badge, Button |
| Facturación | Buscar o conciliar | `/facturas` (#70–#73), `/boletas` (#93, #94), `/notas-credito` (#115, #116), `/notas-debito` (#129), `/guias-remision` (#163, #164, #177) | GET | electronic_documents | ReconciliationService | billing/index | Data Table |
| Facturación | Verificar validez en SUNAT | `/consultar-cpe` (#200–#203) | GET | document_responses | DocumentStatusService | billing/show | Button, Alert |
| Facturación | Recuperar CDR | `/consultar-cdr` (#204) | POST | document_files | DocumentFileService | billing/show | Button |
| Facturación | Descargar XML | `/{tipo}/{id}/xml` (#76, #98, #119, #132, #166, #179) | GET | document_files | DocumentFileService | billing/show | Button, Tooltip |
| Facturación | Descargar CDR | `/{tipo}/{id}/cdr` (#77, #99, #120, #133, #167, #180) | GET | document_files | DocumentFileService | billing/show | Button |
| Facturación | Descargar PDF | `/{tipo}/{id}/pdf?format=` (#78–#81, #100, #101, #121, #134, #168, #181) | GET | document_files | DocumentFileService | billing/show, pos (impresión) | DropdownMenu (formato) |
| Facturación | Corregir rechazados | `PUT /facturas/{id}` (#75, #193, #194), `/boletas/{id}` (#96, #195), `/notas-credito/{id}` (#118, #196), `/notas-debito/{id}` (#131, #197), `/guias-remision/{id}` (#165, #198) | PUT | electronic_documents (revision), document_logs | RejectionService | billing/rejected | Sheet, Form |
| Facturación | Eliminar boleta no aceptada | `/boletas/{id}` (#97) | DELETE | electronic_documents | RejectionService | billing/rejected | AlertDialog |
| Facturación | Nota de crédito | `/notas-credito` (#107–#112) | POST | electronic_documents, sale_returns, stock_movements | CreditNoteService | billing/credit-note | Select, Table, RadioGroup |
| Facturación | Nota de débito | `/notas-debito` (#122–#126) | POST | electronic_documents, sale_installments | DebitNoteService | billing/debit-note | Select, Table |
| Facturación | Resumen diario (envío) | `/resumenes` (#135, #137), `/resumenes/{id}/enviar` (#144, #189) | POST | daily_summaries, daily_summary_items | DailySummaryService | billing/summaries | Table, Button |
| Facturación | Estado, XML y CDR del RC | `/resumenes/{id}/estado` (#141), `/xml` (#142), `/cdr` (#143), listar (#138–#140) | GET | daily_summaries, document_files | DailySummaryService | billing/summaries | Badge, Accordion |
| Facturación | Anular boleta (RC) | `/resumenes` con `anular[]` (#136) | POST | daily_summaries, electronic_documents | VoidingService | billing/void-wizard | Dialog, AlertDialog |
| Facturación | Comunicación de baja | `/anulaciones` (#145–#148), `/{id}/enviar` (#155, #190) | POST | voided_communications(+items) | VoidingService | billing/void-wizard, billing/voidings | Dialog, AlertDialog |
| Facturación | Estado, XML y CDR de la baja | `/anulaciones` (#149, #150), `/{id}` (#151), `/estado` (#152), `/xml` (#153), `/cdr` (#154) | GET | voided_communications, document_files | VoidingService | billing/voidings | Table, Badge |
| Guías | GRR | `/guias-remision` (#156–#161), `/{id}/estado` (#169, #182) | POST/GET | dispatch_guides(+items), electronic_documents | DispatchGuideService | guides/* | Pasos, Combobox |
| Guías | GRT (opcional) | `/guias-remision-transportista` (#170, #172–#176), `/guias-remision` con tipo 31 (#171) | POST | Ídem | DispatchGuideService | guides/* | Ídem |
| Dashboard | Estado fiscal (widget) | `/panel/estado-sunat` (#208), `/sunat/estado` (#199) | GET | — (caché) | DashboardQueryService | dashboard | Card, Badge |
| Reportes | Registro de Ventas SUNAT | `/reportes/registro-ventas` (#217, #224, #225) | GET | report_exports | ReportExportService | reports/* | Date Range Picker, Button |
| Reportes | Exportación ZIP contable | `/comprobantes/exportar-zip` (#205) | GET | report_exports | ReportExportService | reports/* | Button, Progress |
| Webhooks | Notificación de estado | (entrada) `webhook_url` configurado con `PUT /empresa` (#5) | POST entrante | webhook_events | SunatWebhookService | — | — |

## 3. Rutas no usadas, opcionales o diferidas (cobertura del 100 %)

| Rutas (#) | Decisión | Motivo |
|---|---|---|
| `DELETE /empresa` (#10) | ⛔ | Destructivo; se gestiona en el panel del proveedor |
| `/clientes` CRUD (#25–#31) | ⚙️ | Maestro local; la emisión envía el cliente embebido |
| `/suscripcion` POST/PUT (#40–#43), `/suscripcion/pagos` (#44) | ⚙️ | Cobro de la suscripción fuera del POS (solo lectura de plan y uso) |
| `/{tipo}/{id}/reenviar` (#67, #103, #114, #128) | ⚙️ | Alias de `/enviar` |
| `/{tipo}/{id}/pagos` (#68, #69, #82, #83, #104–#106) | ⚙️ | Cobranzas locales; sincronizar solo si se usa el panel de la API |
| `/facturas/masivo` (#84) | ⏳ | Fase posterior |
| `/panel/*` excepto estado-sunat (#206, #207, #209–#216) | ⚙️ | El dashboard comercial es local |
| `/reportes/*` restantes (#218–#223) | ⚙️ | Complementarios |
| `/sire/*` (#226–#263) | ⏳ | Módulo de compras y contabilidad futuro |
| `/retenciones` (#264–#276, #191), `/percepciones` (#277–#292, #192), `/reversiones` (#293–#296) | ⏳ | Solo agentes designados |
| `/cotizaciones` (#297–#303), `/notas-venta` (#304–#311) | ⛔ | Se gestionan en local (evita duplicidad y consumo de cupo) |
| `/liquidaciones-compra` (#322–#334) | ⏳ | Módulo de compras futuro |
| Alias `/api/sunat/*` (#335–#346) | ⛔ | Duplican `/api/v1` |
| `/debug/lookup`, `/bridge/*` (#348–#351) | ⛔ | Internos del proveedor |
| `GET /empresa` (#4) | — | Duplicado de #3 |
