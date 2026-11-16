<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Datos fiscales de la empresa (docs/analisis/07 §2). Se llenan con la
     * sincronización desde GET /empresa, previa confirmación del usuario.
     */
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('fiscal_address')->nullable()->after('trade_name');
            $table->char('ubigeo', 6)->nullable()->after('fiscal_address');
            $table->string('department', 100)->nullable()->after('ubigeo');
            $table->string('province', 100)->nullable()->after('department');
            $table->string('district', 100)->nullable()->after('province');
            $table->json('phones')->nullable()->after('district');
            $table->json('emails')->nullable()->after('phones');
            $table->string('logo_path')->nullable()->after('emails');
            $table->string('thanks_message')->nullable()->after('logo_path');
            $table->timestamp('api_synced_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'fiscal_address', 'ubigeo', 'department', 'province', 'district',
                'phones', 'emails', 'logo_path', 'thanks_message', 'api_synced_at',
            ]);
        });
    }
};
