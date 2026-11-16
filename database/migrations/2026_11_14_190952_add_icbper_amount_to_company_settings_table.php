<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Monto del ICBPER por bolsa plástica (S/ 0.50 desde 2023). Configurable
     * porque lo fija la ley de cada año.
     */
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->decimal('icbper_amount', 6, 2)->default(0.50)->after('igv_rate_override');
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn('icbper_amount');
        });
    }
};
