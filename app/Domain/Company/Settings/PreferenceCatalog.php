<?php

namespace App\Domain\Company\Settings;

use App\Domain\Billing\Enums\CreditNoteReason;
use App\Domain\Billing\Enums\DebitNoteReason;
use App\Domain\Billing\Enums\TransferReason;

/**
 * Catálogo ÚNICO de preferencias de operación por empresa. La pantalla
 * Configuración › Preferencias se dibuja a partir de aquí: para agregar una
 * preferencia basta con declararla en este archivo y leerla con
 * Preferences::get().
 *
 * Tipos: boolean, integer, decimal (texto), string, select, multiselect,
 * decimal_list. `column` indica que vive en una columna propia de
 * company_settings (las demás, en el JSON `preferences`).
 *
 * @phpstan-type Definition array{
 *     group: string,
 *     label: string,
 *     help?: string,
 *     type: 'boolean'|'integer'|'decimal'|'string'|'select'|'multiselect'|'decimal_list',
 *     default: bool|int|string|list<string>,
 *     column?: bool,
 *     min?: int|float,
 *     max?: int|float,
 *     pattern?: string,
 *     options?: array<int|string, string>,
 *     suffix?: string,
 *     uppercase?: bool,
 * }
 */
final class PreferenceCatalog
{
    /**
     * @return array<string, string>
     */
    public static function groups(): array
    {
        return [
            'ventas' => 'Ventas y punto de venta',
            'impuestos' => 'Impuestos',
            'facturacion' => 'Facturación electrónica',
            'notas' => 'Notas de crédito y débito',
            'anulaciones' => 'Anulaciones y resúmenes diarios',
            'guias' => 'Guías de remisión',
            'caja' => 'Caja',
            'inventario' => 'Inventario',
            'numeracion' => 'Numeración interna',
            'panel' => 'Panel',
            'reportes' => 'Reportes',
        ];
    }

    /**
     * @return array<string, Definition>
     */
    public static function definitions(): array
    {
        $kinds = ['factura' => 'Factura', 'boleta' => 'Boleta', 'nota_venta' => 'Nota de venta'];

        return [
            // Reportes
            'reports_preview_rows' => [
                'group' => 'reportes', 'type' => 'integer', 'default' => 100, 'min' => 10, 'max' => 1000,
                'label' => 'Filas en la vista previa', 'suffix' => 'filas',
                'help' => 'Para ver todo, exporta a Excel.',
            ],
            'reports_pdf_max_rows' => [
                'group' => 'reportes', 'type' => 'integer', 'default' => 3000, 'min' => 100, 'max' => 20000,
                'label' => 'Máximo de filas en un PDF', 'suffix' => 'filas',
                'help' => 'El PDF se arma en memoria; para más filas se usa Excel, que no tiene límite.',
            ],
            'reports_max_range_days' => [
                'group' => 'reportes', 'type' => 'integer', 'default' => 366, 'min' => 0, 'max' => 3660,
                'label' => 'Rango máximo de fechas', 'suffix' => 'días',
                'help' => 'Con 0 no hay límite.',
            ],
            'reports_retention_days' => [
                'group' => 'reportes', 'type' => 'integer', 'default' => 7, 'min' => 1, 'max' => 90,
                'label' => 'Conservar los archivos exportados durante', 'suffix' => 'días',
            ],
            'reports_zip_documents' => [
                'group' => 'reportes', 'type' => 'string', 'default' => 'facturas', 'pattern' => '/^[a-z_-]{1,30}(,[a-z_-]{1,30}){0,9}$/',
                'label' => 'Valores de «documentos» para el ZIP contable (separados por coma)',
                'help' => 'La colección solo documenta «facturas». Agrega otros (p. ej. boletas) cuando el proveedor los confirme.',
            ],
            'reports_aging_buckets' => [
                'group' => 'reportes', 'type' => 'string', 'default' => '30,60,90', 'pattern' => '/^\d{1,4}(,\d{1,4}){0,5}$/',
                'label' => 'Tramos de antigüedad de la deuda (días, separados por coma)',
                'help' => 'Por ejemplo 30, 60 y 90 dan: por vencer, 1–30, 31–60, 61–90 y más de 90.',
            ],

            // Panel
            'dashboard_cache_seconds' => [
                'group' => 'panel', 'type' => 'integer', 'default' => 60, 'min' => 0, 'max' => 3600,
                'label' => 'Actualizar los indicadores cada', 'suffix' => 'segundos',
                'help' => 'Con 0 se calculan en cada visita (más carga en la base de datos).',
            ],
            'dashboard_daily_days' => [
                'group' => 'panel', 'type' => 'integer', 'default' => 30, 'min' => 7, 'max' => 120,
                'label' => 'Días del gráfico de ventas diarias', 'suffix' => 'días',
            ],
            'dashboard_top_products' => [
                'group' => 'panel', 'type' => 'integer', 'default' => 10, 'min' => 3, 'max' => 30,
                'label' => 'Productos en el ranking de más vendidos',
            ],
            'dashboard_cash_open_alert_hours' => [
                'group' => 'panel', 'type' => 'integer', 'default' => 24, 'min' => 1, 'max' => 168,
                'label' => 'Avisar si un turno de caja sigue abierto más de', 'suffix' => 'horas',
            ],
            'dashboard_show_fiscal_status' => [
                'group' => 'panel', 'type' => 'boolean', 'default' => true,
                'label' => 'Mostrar el estado de SUNAT según la API',
            ],

            // Ventas
            'sales_enabled_document_kinds' => [
                'group' => 'ventas', 'type' => 'multiselect', 'options' => $kinds,
                'default' => ['factura', 'boleta', 'nota_venta'],
                'label' => 'Comprobantes disponibles en el POS',
                'help' => 'El Nuevo RUS nunca emite facturas, aunque estén marcadas.',
            ],
            'sales_default_document_kind' => [
                'group' => 'ventas', 'type' => 'select', 'options' => $kinds, 'default' => 'boleta',
                'label' => 'Comprobante predeterminado del POS',
            ],
            'boleta_identification_threshold' => [
                'group' => 'ventas', 'type' => 'decimal', 'column' => true, 'default' => '700.00', 'min' => 0, 'max' => 99999999,
                'label' => 'Monto desde el que la boleta exige identificar al cliente', 'suffix' => 'S/',
            ],
            'sales_require_cash_session' => [
                'group' => 'ventas', 'type' => 'boolean', 'default' => true,
                'label' => 'Cobrar exige un turno de caja abierto',
                'help' => 'Si se desactiva, los cobros sin turno se registran sin movimiento de caja.',
            ],
            'sales_allow_credit' => [
                'group' => 'ventas', 'type' => 'boolean', 'default' => true,
                'label' => 'Permitir ventas al crédito',
            ],
            'sales_max_installments' => [
                'group' => 'ventas', 'type' => 'integer', 'default' => 36, 'min' => 1, 'max' => 120,
                'label' => 'Máximo de cuotas por venta al crédito',
            ],
            'sales_installment_interval_days' => [
                'group' => 'ventas', 'type' => 'integer', 'default' => 30, 'min' => 1, 'max' => 365,
                'label' => 'Días entre cuotas (sugerido en el POS)', 'suffix' => 'días',
            ],
            'sales_quick_cash_amounts' => [
                'group' => 'ventas', 'type' => 'decimal_list', 'default' => ['10.00', '20.00', '50.00', '100.00', '200.00'],
                'label' => 'Montos rápidos de efectivo en el cobro',
                'help' => 'Se muestran los que superan el total de la venta.',
            ],
            'sales_void_reason_min_length' => [
                'group' => 'ventas', 'type' => 'integer', 'default' => 5, 'min' => 1, 'max' => 200,
                'label' => 'Largo mínimo del motivo de anulación', 'suffix' => 'caracteres',
            ],

            // Facturación electrónica
            'billing_enabled' => [
                'group' => 'facturacion', 'type' => 'boolean', 'default' => true,
                'label' => 'Emitir el comprobante automáticamente al confirmar la venta',
                'help' => 'Si se desactiva, el comprobante queda «por emitir» hasta que alguien pulse «Emitir».',
            ],
            'auto_send' => [
                'group' => 'facturacion', 'type' => 'boolean', 'column' => true, 'default' => true,
                'label' => 'Enviar a SUNAT al crear (enviar_automatico)',
                'help' => 'Si se desactiva, la API registra el comprobante y el envío se hace con el botón «Enviar a SUNAT».',
            ],
            'billing_pos_send_mode_choice' => [
                'group' => 'facturacion', 'type' => 'boolean', 'default' => true,
                'label' => 'Elegir el envío a SUNAT al cobrar (POS)',
                'help' => 'Boletas: individual, resumen diario o manual. Facturas: directo o manual. Por defecto se propone el envío automático configurado arriba.',
            ],
            'boleta_send_mode' => [
                'group' => 'facturacion', 'type' => 'select', 'column' => true, 'default' => 'individual',
                'options' => ['individual' => 'Individual (cada boleta se envía)', 'resumen' => 'Resumen diario (solo_registro)'],
                'label' => 'Envío de boletas',
            ],
            'default_pdf_format' => [
                'group' => 'facturacion', 'type' => 'select', 'column' => true, 'default' => 'ticket-80',
                'options' => ['a4' => 'A4', 'a5' => 'A5', 'ticket-80' => 'Ticket 80 mm', 'ticket-58' => 'Ticket 58 mm'],
                'label' => 'Formato de PDF predeterminado',
            ],
            'billing_download_files' => [
                'group' => 'facturacion', 'type' => 'multiselect', 'default' => ['xml', 'cdr', 'pdf'],
                'options' => ['xml' => 'XML firmado', 'cdr' => 'CDR de SUNAT', 'pdf' => 'PDF (formato predeterminado)'],
                'label' => 'Archivos que se guardan al aceptarse',
            ],
            'billing_discount_mode' => [
                'group' => 'facturacion', 'type' => 'select', 'default' => 'precio_efectivo',
                'options' => ['precio_efectivo' => 'Precio unitario con el descuento aplicado', 'descuento_linea' => 'Campo «descuentos» por ítem (código 00)'],
                'label' => 'Cómo se envían los descuentos a la API',
                'help' => 'Pendiente de verificar en beta si el monto de «descuentos» lleva IGV.',
            ],
            'billing_poll_initial_seconds' => [
                'group' => 'facturacion', 'type' => 'integer', 'default' => 30, 'min' => 5, 'max' => 3600,
                'label' => 'Primera consulta de estado tras emitir', 'suffix' => 'segundos',
                'help' => 'Cada consulta siguiente espera el cuádruple (máximo una hora).',
            ],
            'billing_poll_max_attempts' => [
                'group' => 'facturacion', 'type' => 'integer', 'default' => 8, 'min' => 1, 'max' => 50,
                'label' => 'Consultas de estado antes de marcar «requiere revisión»',
            ],
            'billing_pdf_format_param' => [
                'group' => 'facturacion', 'type' => 'select', 'default' => 'format',
                'options' => ['format' => 'format (ejemplos #79–#81)', 'formato' => 'formato (ejemplo #78)'],
                'label' => 'Nombre del parámetro de formato del PDF en la API',
            ],
            'billing_realtime' => [
                'group' => 'facturacion', 'type' => 'boolean', 'default' => true,
                'label' => 'Emitir en tiempo real al confirmar (sin cola)',
                'help' => 'El comprobante se envía a la API en el mismo momento de la venta y se espera la respuesta de SUNAT.',
            ],
            'billing_realtime_wait_seconds' => [
                'group' => 'facturacion', 'type' => 'integer', 'default' => 15, 'min' => 0, 'max' => 60,
                'label' => 'Esperar la respuesta de SUNAT hasta', 'suffix' => 'segundos',
                'help' => 'La API envía a SUNAT unos segundos después de registrar. Con 0 no se espera (queda para la consulta programada).',
            ],
            'billing_realtime_poll_seconds' => [
                'group' => 'facturacion', 'type' => 'integer', 'default' => 2, 'min' => 1, 'max' => 10,
                'label' => 'Consultar el estado cada', 'suffix' => 'segundos',
            ],
            'billing_verify_updates_status' => [
                'group' => 'facturacion', 'type' => 'boolean', 'default' => true,
                'label' => 'Si la verificación en SUNAT confirma otro estado, actualizar el comprobante',
                'help' => 'Por ejemplo, un comprobante «requiere revisión» que SUNAT informa como aceptado.',
            ],
            'billing_correction_updates_customer' => [
                'group' => 'facturacion', 'type' => 'boolean', 'default' => true,
                'label' => 'Al corregir el cliente de un comprobante, actualizar también el maestro y la venta',
            ],
            'billing_idempotency_header' => [
                'group' => 'facturacion', 'type' => 'string', 'default' => '', 'pattern' => '/^[A-Za-z0-9-]{0,40}$/',
                'label' => 'Cabecera de idempotencia de la API',
                'help' => 'Vacío = no se envía. La colección no documenta ninguna; completar solo si el proveedor la confirma (p. ej. Idempotency-Key).',
            ],

            // Notas de crédito y débito
            'credit_note_reasons' => [
                'group' => 'notas', 'type' => 'multiselect', 'options' => CreditNoteReason::labels(),
                'default' => ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12'],
                'label' => 'Motivos de nota de crédito disponibles',
            ],
            'credit_note_stock_reasons' => [
                'group' => 'notas', 'type' => 'multiselect', 'options' => CreditNoteReason::labels(),
                'default' => ['01', '02', '06', '07'],
                'label' => 'Motivos que reingresan el stock al aceptarse',
                'help' => 'Solo afecta a productos que controlan stock.',
            ],
            'credit_note_refund_default' => [
                'group' => 'notas', 'type' => 'select', 'default' => 'automatico',
                'options' => [
                    'automatico' => 'Automático: primero reduce la deuda; el resto se devuelve en dinero',
                    'efectivo' => 'Devolver dinero (queda pendiente para la caja)',
                    'saldo' => 'Solo reducir la deuda del cliente',
                    'ninguno' => 'Sin efecto en dinero',
                ],
                'label' => 'Efecto en dinero de las notas de crédito (sugerido)',
            ],
            'debit_note_reasons' => [
                'group' => 'notas', 'type' => 'multiselect', 'options' => DebitNoteReason::labels(),
                'default' => ['01', '02', '03', '11', '12'],
                'label' => 'Motivos de nota de débito disponibles',
            ],
            'debit_note_due_days' => [
                'group' => 'notas', 'type' => 'integer', 'default' => 0, 'min' => 0, 'max' => 365,
                'label' => 'Días para pagar una nota de débito', 'suffix' => 'días',
                'help' => 'Se agrega como cuota por cobrar en la venta al aceptarse.',
            ],

            // Anulaciones y resúmenes diarios
            'void_deadline_days' => [
                'group' => 'anulaciones', 'type' => 'integer', 'default' => 7, 'min' => 1, 'max' => 30,
                'label' => 'Plazo para anular por baja o resumen', 'suffix' => 'días desde la emisión',
                'help' => 'Plazo de SUNAT (hoy 7 días). Fuera de plazo se ofrece la nota de crédito por anulación (motivo 01).',
            ],
            'void_alert_days' => [
                'group' => 'anulaciones', 'type' => 'integer', 'default' => 5, 'min' => 0, 'max' => 30,
                'label' => 'Avisar que el plazo vence desde el día', 'suffix' => 'días desde la emisión',
            ],
            'billing_summary_auto' => [
                'group' => 'anulaciones', 'type' => 'boolean', 'default' => true,
                'label' => 'Enviar automáticamente el resumen diario de boletas',
                'help' => 'Aplica cuando las boletas se envían por resumen (Facturación electrónica › Envío de boletas).',
            ],
            'billing_summary_time' => [
                'group' => 'anulaciones', 'type' => 'string', 'default' => '23:00', 'pattern' => '/^([01]\d|2[0-3]):[0-5]\d$/',
                'label' => 'Hora del resumen diario automático', 'help' => 'Formato 24 h, p. ej. 23:00 (hora de Lima).',
            ],

            // Guías de remisión
            'guide_transfer_reasons' => [
                'group' => 'guias', 'type' => 'multiselect', 'options' => TransferReason::labels(),
                'default' => ['01', '02', '03', '04', '05', '06', '07', '08', '09', '13', '14', '17', '18', '19'],
                'label' => 'Motivos de traslado disponibles',
            ],
            'guide_default_transport_mode' => [
                'group' => 'guias', 'type' => 'select', 'default' => '02',
                'options' => ['01' => 'Transporte público (transportista)', '02' => 'Transporte privado (vehículo propio)'],
                'label' => 'Modalidad de transporte predeterminada',
            ],
            'guide_default_weight_unit' => [
                'group' => 'guias', 'type' => 'select', 'default' => 'KGM',
                'options' => ['KGM' => 'Kilogramos (KGM)', 'TNE' => 'Toneladas (TNE)'],
                'label' => 'Unidad de peso predeterminada',
            ],

            // Impuestos
            'icbper_amount' => [
                'group' => 'impuestos', 'type' => 'decimal', 'column' => true, 'default' => '0.50', 'min' => 0, 'max' => 100,
                'label' => 'ICBPER por bolsa plástica', 'suffix' => 'S/',
                'help' => 'Monto fijado por ley para el año en curso.',
            ],
            'ivap_rate' => [
                'group' => 'impuestos', 'type' => 'decimal', 'default' => '4.00', 'min' => 0, 'max' => 100,
                'label' => 'Tasa del IVAP (arroz pilado)', 'suffix' => '%',
            ],

            // Caja
            'cash_denominations' => [
                'group' => 'caja', 'type' => 'decimal_list',
                'default' => ['200.00', '100.00', '50.00', '20.00', '10.00', '5.00', '2.00', '1.00', '0.50', '0.20', '0.10'],
                'label' => 'Billetes y monedas para el arqueo',
            ],
            'cash_difference_tolerance' => [
                'group' => 'caja', 'type' => 'decimal', 'default' => '0.00', 'min' => 0, 'max' => 1000,
                'label' => 'Diferencia de cierre tolerada sin motivo', 'suffix' => 'S/',
                'help' => 'Diferencias mayores exigen explicar el motivo al cerrar.',
            ],
            'cash_allow_overdraw' => [
                'group' => 'caja', 'type' => 'boolean', 'default' => false,
                'label' => 'Permitir egresos mayores al efectivo disponible',
            ],

            // Inventario
            'allow_negative_stock' => [
                'group' => 'inventario', 'type' => 'boolean', 'column' => true, 'default' => false,
                'label' => 'Permitir vender o sacar sin stock (stock negativo)',
            ],

            // Numeración interna
            'sales_number_prefix' => [
                'group' => 'numeracion', 'type' => 'string', 'default' => 'V-', 'pattern' => '/^[A-Z0-9-]{0,6}$/', 'uppercase' => true,
                'label' => 'Prefijo de ventas', 'help' => 'Hasta 6 caracteres: letras mayúsculas, números o guion.',
            ],
            'adjustment_number_prefix' => [
                'group' => 'numeracion', 'type' => 'string', 'default' => 'AJ-', 'pattern' => '/^[A-Z0-9-]{0,6}$/', 'uppercase' => true,
                'label' => 'Prefijo de ajustes de inventario',
            ],
            'transfer_number_prefix' => [
                'group' => 'numeracion', 'type' => 'string', 'default' => 'TR-', 'pattern' => '/^[A-Z0-9-]{0,6}$/', 'uppercase' => true,
                'label' => 'Prefijo de transferencias',
            ],
            'cash_session_number_prefix' => [
                'group' => 'numeracion', 'type' => 'string', 'default' => 'CJ-', 'pattern' => '/^[A-Z0-9-]{0,6}$/', 'uppercase' => true,
                'label' => 'Prefijo de turnos de caja',
            ],
            'number_padding' => [
                'group' => 'numeracion', 'type' => 'integer', 'default' => 6, 'min' => 1, 'max' => 10,
                'label' => 'Dígitos de la numeración interna', 'help' => 'Con 6: V-000123.',
            ],
        ];
    }
}
