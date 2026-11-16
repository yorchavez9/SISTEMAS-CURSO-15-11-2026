<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Movimientos manuales de inventario: entradas (inventario inicial,
     * compras), salidas (mermas, daños) y conteos físicos. Afectan el stock
     * solo al aprobarse.
     */
    public function up(): void
    {
        Schema::create('inventory_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('reason', 30);
            $table->string('status', 20)->default('borrador');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('inventory_adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_adjustment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // Entrada/salida: cantidad a mover. Conteo: cantidad contada.
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_cost', 16, 6)->nullable();
            // Se completan al aprobar (stock del sistema y diferencia aplicada).
            $table->decimal('system_quantity', 14, 4)->nullable();
            $table->decimal('difference', 14, 4)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_adjustment_items');
        Schema::dropIfExists('inventory_adjustments');
    }
};
