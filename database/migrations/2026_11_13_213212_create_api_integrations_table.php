<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Credenciales de la API SUNAT por empresa (docs/analisis/05 §3).
     * api_key y api_secret se guardan cifrados (cast `encrypted`); por eso
     * son TEXT. El secret nunca sale del backend.
     */
    public function up(): void
    {
        Schema::create('api_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('base_url');
            $table->text('api_key');
            $table->char('api_key_last4', 4);
            $table->text('api_secret');
            $table->unsignedInteger('credential_version')->default(1);
            $table->string('status', 30)->default('sin_validar');
            $table->timestamp('last_validated_at')->nullable();
            $table->string('last_error_code', 50)->nullable();
            $table->string('last_error_message', 500)->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_integrations');
    }
};
