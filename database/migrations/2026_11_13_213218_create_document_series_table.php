<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Series de comprobantes (réplica de /series de la API). La API
     * administra el correlativo; last_number es la réplica local y nunca
     * disminuye (docs/analisis/05 §4).
     */
    public function up(): void
    {
        Schema::create('document_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('api_id')->nullable();
            $table->string('document_type', 30);
            $table->string('series', 4);
            $table->unsignedInteger('last_number')->default(0);
            $table->string('numbering_mode', 20)->default('api');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'document_type', 'series']);
            $table->unique(['company_id', 'api_id']);
            $table->index(['company_id', 'establishment_id', 'document_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_series');
    }
};
