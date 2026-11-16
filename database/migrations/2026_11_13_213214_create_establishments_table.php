<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sucursales / establecimientos (réplica de /sucursales de la API con
     * datos locales). cod_local "0000" = domicilio fiscal.
     */
    public function up(): void
    {
        Schema::create('establishments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('api_id')->nullable();
            $table->char('cod_local', 4);
            $table->string('name');
            $table->string('address');
            $table->char('ubigeo', 6)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_main')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'cod_local']);
            $table->unique(['company_id', 'api_id']);
            $table->index(['company_id', 'is_active']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->foreignId('default_establishment_id')
                ->nullable()
                ->after('thanks_message')
                ->constrained('establishments')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_establishment_id');
        });

        Schema::dropIfExists('establishments');
    }
};
