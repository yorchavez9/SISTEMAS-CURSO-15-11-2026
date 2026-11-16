<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sincronizaciones con la API: cada una guarda las diferencias
     * detectadas y cuáles aplicó el usuario (nada se sobrescribe sin
     * confirmación, docs/analisis/05 §9).
     */
    public function up(): void
    {
        Schema::create('api_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 20);
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('borrador');
            $table->json('summary')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'created_at']);
        });

        Schema::create('api_sync_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_sync_log_id')->constrained()->cascadeOnDelete();
            $table->string('entity', 20);
            $table->string('entity_key', 100);
            $table->string('label');
            $table->string('action', 30);
            $table->json('local_values')->nullable();
            $table->json('remote_values')->nullable();
            $table->string('status', 20)->default('pendiente');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_sync_changes');
        Schema::dropIfExists('api_sync_logs');
    }
};
