<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Datos de traslado de la guía de remisión remitente (tipo 09). El ciclo
     * fiscal (estado, ticket, archivos, bitácora) vive en electronic_documents.
     */
    public function up(): void
    {
        Schema::create('dispatch_guides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('electronic_document_id')->unique()->constrained()->cascadeOnDelete();
            $table->nullableMorphs('source'); // venta o transferencia
            $table->char('transfer_reason', 2);
            $table->char('transport_mode', 2);
            $table->date('transfer_date');
            $table->date('delivery_to_carrier_date')->nullable();
            $table->decimal('total_weight', 12, 3);
            $table->string('weight_unit', 3);
            $table->unsignedInteger('packages')->nullable();
            $table->char('start_ubigeo', 6);
            $table->string('start_address');
            $table->char('start_ruc', 11)->nullable();
            $table->string('start_cod_local', 4)->nullable();
            $table->char('end_ubigeo', 6);
            $table->string('end_address');
            $table->char('end_ruc', 11)->nullable();
            $table->string('end_cod_local', 4)->nullable();
            $table->json('carrier')->nullable();
            $table->json('vehicle')->nullable();
            $table->json('drivers')->nullable();
            $table->json('indicators')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'transfer_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispatch_guides');
    }
};
