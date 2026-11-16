<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sucursales en las que puede operar un usuario. Sin filas = todas las
     * de la empresa (se usará desde la Fase 7, caja y POS).
     */
    public function up(): void
    {
        Schema::create('establishment_user', function (Blueprint $table) {
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['establishment_id', 'user_id']);
            $table->index(['company_id', 'user_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('default_establishment_id')
                ->nullable()
                ->after('default_company_id')
                ->constrained('establishments')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_establishment_id');
        });

        Schema::dropIfExists('establishment_user');
    }
};
