<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Preferencias de operación por empresa (catálogo en
     * App\Domain\Company\Settings\PreferenceCatalog). Solo se guardan los
     * valores que difieren del valor por defecto.
     */
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->json('preferences')->nullable()->after('plan_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn('preferences');
        });
    }
};
