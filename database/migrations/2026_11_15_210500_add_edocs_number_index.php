<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Búsqueda de comprobantes por número sin serie (rama de FastListing).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('electronic_documents', fn (Blueprint $table) => $table->index(['company_id', 'number'], 'edocs_company_number'));
    }

    public function down(): void
    {
        Schema::table('electronic_documents', fn (Blueprint $table) => $table->dropIndex('edocs_company_number'));
    }
};
