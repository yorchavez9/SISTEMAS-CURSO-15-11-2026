<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices de la Fase 11, medidos con 100 000 ventas (EXPLAIN en
 * docs/avance.md). Los «cover» permiten resolver las agregaciones del panel
 * leyendo solo el índice, sin tocar las filas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            // Panel: totales por rango, por tipo, por sucursal y por día.
            $table->index(['company_id', 'issued_at', 'status', 'document_kind', 'establishment_id', 'total'], 'sales_dash_cover');
            // Listado ordenado por total y saldo por cobrar.
            $table->index(['company_id', 'total'], 'sales_company_total');
            $table->index(['company_id', 'balance'], 'sales_company_balance');
        });

        Schema::table('payments', function (Blueprint $table) {
            // Panel: ingresos y medios de pago por rango.
            $table->index(['company_id', 'paid_at', 'status', 'payment_method_id', 'amount'], 'payments_dash_cover');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            // Productos más vendidos: sin leer las filas de los ítems.
            $table->index(['sale_id', 'product_id', 'code', 'quantity', 'total'], 'sale_items_top_cover');
        });

        Schema::table('electronic_documents', function (Blueprint $table) {
            // Conteos por estado y tipo; filtros del listado.
            $table->index(['company_id', 'status', 'document_type', 'issue_date'], 'edocs_status_cover');
            $table->index(['company_id', 'refund_status'], 'edocs_refund');
            // Búsqueda por documento (prefijo) y por nombre (prefijo).
            $table->index(['company_id', 'customer_doc_number'], 'edocs_customer_doc');
            $table->index(['company_id', 'customer_name'], 'edocs_customer_name');
            $table->index(['company_id', 'series', 'number'], 'edocs_series_number');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex('sales_dash_cover');
            $table->dropIndex('sales_company_total');
            $table->dropIndex('sales_company_balance');
        });
        Schema::table('payments', fn (Blueprint $table) => $table->dropIndex('payments_dash_cover'));
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropIndex('sale_items_top_cover'));
        Schema::table('electronic_documents', function (Blueprint $table) {
            foreach (['edocs_status_cover', 'edocs_refund', 'edocs_customer_doc', 'edocs_customer_name', 'edocs_series_number'] as $index) {
                $table->dropIndex($index);
            }
        });
    }
};
