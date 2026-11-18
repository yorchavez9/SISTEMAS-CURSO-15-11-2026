<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada comprobante recuerda en qué cuenta/servidor de la API se emitió.
 * El `api_id` solo tiene sentido en ese servidor; al cambiar las
 * credenciales a otra cuenta, el listado muestra solo los de la cuenta
 * conectada y nunca se consulta un ID en el servidor equivocado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('electronic_documents', function (Blueprint $table) {
            $table->string('api_host')->nullable()->after('api_id');
            $table->index(['company_id', 'api_host'], 'edocs_company_api_host');
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('electronic_documents', function (Blueprint $table) {
            $table->dropIndex('edocs_company_api_host');
            $table->dropColumn('api_host');
        });
    }

    /**
     * Reconstruye el host de cada comprobante con el historial de cambios
     * de credenciales (bitácora): vale la URL vigente al crearse.
     */
    private function backfill(): void
    {
        $host = fn (?string $url): ?string => $url ? strtolower((string) parse_url($url, PHP_URL_HOST)) ?: null : null;

        foreach (DB::table('electronic_documents')->distinct()->pluck('company_id') as $companyId) {
            $events = Schema::hasTable('activity_log')
                ? DB::table('activity_log')
                    ->where('company_id', $companyId)
                    ->where('description', 'Credenciales de la API actualizadas')
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->get(['properties', 'created_at'])
                    ->map(fn ($e) => [
                        'at' => $e->created_at,
                        'host' => $host(json_decode((string) $e->properties, true)['base_url'] ?? null),
                    ])
                    ->filter(fn (array $e) => $e['host'] !== null)
                    ->values()
                : collect();

            foreach ($events as $i => $event) {
                $next = $events[$i + 1]['at'] ?? null;
                DB::table('electronic_documents')
                    ->where('company_id', $companyId)
                    ->whereNull('api_host')
                    ->when($i > 0, fn ($q) => $q->where('created_at', '>=', $event['at']))
                    ->when($next !== null, fn ($q) => $q->where('created_at', '<', $next))
                    ->update(['api_host' => $event['host']]);
            }

            // Sin historial: la URL vigente.
            $current = $host(DB::table('api_integrations')->where('company_id', $companyId)->value('base_url'));
            DB::table('electronic_documents')
                ->where('company_id', $companyId)
                ->whereNull('api_host')
                ->update(['api_host' => $current]);
        }
    }
};
