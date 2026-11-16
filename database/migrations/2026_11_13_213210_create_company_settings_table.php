<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Parámetros tributarios y operativos por empresa (1:1). La tasa de IGV
     * se sincroniza de `tasa_igv_vigente` de la API: nunca va fija en código.
     */
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->foreignId('company_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('tax_regime', 20)->default('general');
            $table->string('nrus_category', 5)->nullable();
            $table->decimal('igv_rate', 7, 4)->default(18);
            $table->decimal('igv_rate_override', 7, 4)->nullable();
            $table->string('sunat_environment', 20)->default('beta');
            $table->boolean('auto_send')->default(true);
            $table->string('boleta_send_mode', 20)->default('individual');
            $table->decimal('boleta_identification_threshold', 14, 2)->default(700);
            $table->boolean('allow_negative_stock')->default(false);
            $table->string('default_pdf_format', 20)->default('ticket-80');
            $table->char('default_currency', 3)->default('PEN');
            $table->json('plan_snapshot')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
