<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Comprobantes electrónicos (docs/analisis/07 §6). El documento congela
     * los datos del cliente, los ítems y los totales al crearse; `status` es
     * el estado interno y `sunat_status`, la réplica del estado en la API.
     */
    public function up(): void
    {
        Schema::create('electronic_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $table->foreignId('document_series_id')->nullable()->constrained('document_series')->nullOnDelete();
            $table->nullableMorphs('source');
            $table->char('document_type', 2);
            $table->string('series', 4);
            $table->unsignedInteger('number')->nullable();
            $table->date('issue_date');
            $table->date('due_date')->nullable();
            $table->char('currency', 3);
            $table->string('operation_type', 4)->default('0101');
            $table->string('payment_condition', 10);
            $table->char('customer_doc_type', 1);
            $table->string('customer_doc_number', 15);
            $table->string('customer_name');
            $table->string('customer_address')->nullable();
            $table->decimal('op_gravadas', 14, 2)->default(0);
            $table->decimal('op_exoneradas', 14, 2)->default(0);
            $table->decimal('op_inafectas', 14, 2)->default(0);
            $table->decimal('op_exportacion', 14, 2)->default(0);
            $table->decimal('op_gratuitas', 14, 2)->default(0);
            $table->decimal('total_discount', 14, 2)->default(0);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('icbper', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->json('api_totals')->nullable();
            $table->boolean('totals_mismatch')->default(false);
            $table->unsignedBigInteger('api_id')->nullable();
            $table->uuid('idempotency_key');
            $table->char('payload_hash', 64)->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->string('send_mode', 20);
            $table->string('status', 30);
            $table->string('sunat_status', 20)->nullable();
            $table->string('sunat_code', 10)->nullable();
            $table->string('sunat_description', 1000)->nullable();
            $table->json('sunat_notes')->nullable();
            $table->string('last_error', 1000)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('status_checks')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'document_type', 'series', 'number'], 'edocs_number_unique');
            $table->unique(['company_id', 'idempotency_key'], 'edocs_idempotency_unique');
            $table->unique(['company_id', 'document_type', 'api_id'], 'edocs_api_id_unique');
            $table->index(['company_id', 'status']);
            $table->index(['sunat_status', 'next_check_at']);
            $table->index(['company_id', 'issue_date']);
        });

        Schema::create('electronic_document_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('electronic_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_number');
            $table->string('code', 60);
            $table->string('description', 500);
            $table->string('unit_code', 5);
            $table->string('sunat_product_code', 20)->nullable();
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_price', 16, 6);
            $table->decimal('unit_value', 16, 6);
            $table->char('igv_affectation', 2);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('base', 14, 2);
            $table->decimal('igv', 14, 2);
            $table->boolean('icbper_applies')->default(false);
            $table->decimal('icbper', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->timestamps();
        });

        Schema::create('electronic_document_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('electronic_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->decimal('amount', 14, 2);
            $table->date('due_date');
            $table->timestamps();
        });

        // Bitácora inmutable: intentos, respuestas (saneadas), descargas y correcciones.
        Schema::create('document_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('electronic_document_id')->constrained()->cascadeOnDelete();
            $table->string('event', 30);
            $table->string('level', 10)->default('info');
            $table->string('message', 1000);
            $table->json('context')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['electronic_document_id', 'id']);
        });

        Schema::create('document_files', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('electronic_document_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('disk', 20);
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size');
            $table->char('sha256', 64);
            $table->timestamp('downloaded_at');
            $table->timestamps();

            $table->unique(['electronic_document_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_files');
        Schema::dropIfExists('document_logs');
        Schema::dropIfExists('electronic_document_installments');
        Schema::dropIfExists('electronic_document_items');
        Schema::dropIfExists('electronic_documents');
    }
};
