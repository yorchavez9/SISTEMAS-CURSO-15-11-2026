<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Historial de certificados digitales. Solo metadatos: el .pfx y su
     * contraseña se envían a la API y NO se guardan aquí.
     */
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('original_filename');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('uploaded_at');
            $table->date('valid_until')->nullable();
            $table->string('status', 20)->default('vigente');
            $table->string('api_message', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'uploaded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
