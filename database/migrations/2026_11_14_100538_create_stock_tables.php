<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stock actual por producto y almacén, y kardex (docs/analisis/07 §3).
     *
     * stock_movements es un libro INMUTABLE: no se actualiza ni se borra;
     * los errores se corrigen con un movimiento inverso. Invariante: la suma
     * de quantity por (producto, almacén) = product_stocks.quantity.
     */
    public function up(): void
    {
        Schema::create('product_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 4)->default(0);
            $table->decimal('min_stock', 14, 4)->default(0);
            $table->decimal('avg_cost', 16, 6)->default(0);
            $table->timestamps();

            $table->unique(['warehouse_id', 'product_id']);
            $table->index(['company_id', 'product_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_cost', 16, 6)->default(0);
            $table->decimal('total_cost', 16, 6)->default(0);
            $table->decimal('balance_quantity', 14, 4);
            $table->decimal('balance_avg_cost', 16, 6);
            $table->nullableMorphs('source');
            $table->string('notes', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'product_id', 'warehouse_id', 'id']);
            $table->index(['company_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('product_stocks');
    }
};
