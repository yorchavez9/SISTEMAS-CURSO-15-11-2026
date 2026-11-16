<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clientes (docs/analisis/07 §4). document_type = catálogo 06 SUNAT:
     * 1 DNI, 4 carné de extranjería, 6 RUC, 7 pasaporte, 0 otros.
     * El maestro vive en MySQL: la emisión envía el cliente embebido.
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->char('document_type', 1);
            $table->string('document_number', 15);
            $table->string('name');
            $table->string('trade_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('credit_limit', 14, 2)->nullable();
            $table->unsignedSmallInteger('credit_days')->nullable();
            $table->string('taxpayer_status', 50)->nullable();
            $table->string('taxpayer_condition', 50)->nullable();
            $table->string('source', 20)->default('manual');
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'document_type', 'document_number']);
            $table->index(['company_id', 'name']);
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('address');
            $table->char('ubigeo', 6)->nullable();
            $table->boolean('is_fiscal')->default(false);
            $table->timestamps();
        });

        Schema::create('customer_lookups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->char('document_type', 1);
            $table->string('document_number', 15);
            $table->string('result', 20);
            $table->json('response_snapshot')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'document_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_lookups');
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customers');
    }
};
