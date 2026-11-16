<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ventas, ítems, cuotas y pagos (docs/analisis/07 §5). Importes en
     * DECIMAL(14,2) y valores unitarios en DECIMAL(16,6). La venta se
     * confirma en una sola transacción; el comprobante electrónico se emite
     * aparte (Fase 8): `document_status` queda en `por_emitir`.
     */
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('sale_number');
            $table->string('document_kind', 20);
            $table->string('document_status', 20);
            $table->char('currency', 3)->default('PEN');
            $table->decimal('exchange_rate', 10, 4)->nullable();
            $table->string('payment_condition', 10);
            $table->decimal('igv_rate', 7, 4);
            $table->decimal('op_gravadas', 14, 2)->default(0);
            $table->decimal('op_exoneradas', 14, 2)->default(0);
            $table->decimal('op_inafectas', 14, 2)->default(0);
            $table->decimal('op_exportacion', 14, 2)->default(0);
            $table->decimal('op_gratuitas', 14, 2)->default(0);
            // Descuento global con IGV (prorrateado en los ítems) y suma de todos los descuentos.
            $table->decimal('global_discount', 14, 2)->default(0);
            $table->decimal('total_discount', 14, 2)->default(0);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('icbper', 14, 2)->default(0);
            $table->decimal('rounding', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->decimal('balance', 14, 2)->default(0);
            $table->string('status', 20);
            $table->string('payment_status', 20);
            $table->timestamp('issued_at');
            $table->date('due_date')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->string('notes', 500)->nullable();
            $table->uuid('idempotency_key');
            $table->timestamps();

            $table->unique(['company_id', 'sale_number']);
            $table->unique(['company_id', 'idempotency_key']);
            $table->index(['company_id', 'issued_at']);
            $table->index(['company_id', 'customer_id']);
            $table->index(['company_id', 'payment_status']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('line_number');
            // Copia del producto al momento de la venta.
            $table->string('code', 60);
            $table->string('description', 500);
            $table->string('unit_code', 5);
            $table->string('sunat_product_code', 20)->nullable();
            $table->char('igv_affectation', 2);
            $table->boolean('tracks_stock');
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_price', 16, 6);
            $table->decimal('unit_value', 16, 6);
            // Descuento con IGV (de la línea + parte del descuento global).
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('base_amount', 14, 2);
            $table->decimal('igv_amount', 14, 2);
            $table->decimal('icbper_amount', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->timestamps();

            $table->index('sale_id');
        });

        Schema::create('sale_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('due_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->string('status', 20)->default('pendiente');
            $table->timestamps();

            $table->unique(['sale_id', 'number']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->decimal('received_amount', 14, 2)->nullable();
            $table->decimal('change_amount', 14, 2)->nullable();
            $table->string('reference', 100)->nullable();
            $table->timestamp('paid_at');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('confirmado');
            $table->unsignedBigInteger('api_payment_id')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'paid_at']);
            $table->index('sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('sale_installments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
