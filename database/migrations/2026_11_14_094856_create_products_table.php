<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Productos y servicios (docs/analisis/07 §3). Los precios incluyen IGV,
     * igual que `precio_unitario` de la API (#46: 2360.00 = 2000 + 18 %).
     * Valores unitarios con 6 decimales; los importes del comprobante se
     * redondean a 2 al calcular la venta (Fase 7).
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('type', 10)->default('bien');
            $table->string('code', 50);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('sunat_product_code', 8)->nullable();
            $table->char('igv_affectation', 2)->default('10');
            $table->boolean('icbper_applies')->default(false);
            $table->decimal('purchase_price', 16, 6)->default(0);
            $table->decimal('sale_price', 16, 6);
            $table->decimal('min_price', 16, 6)->nullable();
            $table->boolean('tracks_stock')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'is_active', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
