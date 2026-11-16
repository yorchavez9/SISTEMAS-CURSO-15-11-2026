<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Unidades de medida (catálogo 03 SUNAT, UN/ECE Rec. 20). Global: el
     * seeder carga las de uso común; sunat_code va tal cual en el
     * comprobante (`unidad`: NIU, ZZ, KGM…).
     */
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('sunat_code', 3)->unique();
            $table->string('name', 100);
            $table->string('symbol', 20);
            $table->boolean('is_service')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
