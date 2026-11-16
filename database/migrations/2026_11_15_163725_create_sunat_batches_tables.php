<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Comunicaciones de baja (RA, /anulaciones), resúmenes diarios de
     * anulación (RC con `anular`) y resúmenes diarios de envío de boletas
     * (RC, /resumenes). Se siguen por ticket con GET /{recurso}/{id}/estado.
     */
    public function up(): void
    {
        Schema::create('sunat_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20); // baja | resumen_anulacion | resumen
            $table->date('reference_date');
            $table->unsignedBigInteger('api_id')->nullable();
            $table->string('ticket', 60)->nullable();
            $table->uuid('idempotency_key');
            $table->string('send_mode', 20);
            $table->string('status', 30);
            $table->string('sunat_status', 20)->nullable();
            $table->string('sunat_code', 10)->nullable();
            $table->string('sunat_description', 1000)->nullable();
            $table->string('last_error', 1000)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('status_checks')->default(0);
            $table->timestamp('next_check_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('effects_applied_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'idempotency_key'], 'batches_idempotency_unique');
            $table->index(['company_id', 'kind', 'reference_date']);
            $table->index(['status', 'next_check_at']);
        });

        Schema::create('sunat_batch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('sunat_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('electronic_document_id')->constrained()->restrictOnDelete();
            $table->string('reason', 250)->nullable();
            $table->string('result', 20)->default('pendiente');
            $table->string('result_message', 500)->nullable();
            $table->timestamps();

            $table->index('electronic_document_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sunat_batch_items');
        Schema::dropIfExists('sunat_batches');
    }
};
