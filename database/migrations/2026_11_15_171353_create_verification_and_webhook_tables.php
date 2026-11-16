<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Verificaciones en SUNAT (consultar-cpe, #200–#203) y webhook de la API.
     * Del token del webhook solo se guarda el hash.
     */
    public function up(): void
    {
        Schema::create('cpe_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('electronic_document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->char('issuer_ruc', 11);
            $table->char('document_type', 2);
            $table->string('series', 4);
            $table->unsignedInteger('number');
            $table->date('issue_date');
            $table->decimal('total', 14, 2);
            $table->string('status', 20)->nullable(); // aceptado | anulado | no_existe | autorizado | no_autorizado
            $table->string('message', 500)->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['company_id', 'created_at']);
        });

        Schema::table('api_integrations', function (Blueprint $table) {
            $table->char('webhook_token_hash', 64)->nullable()->after('locked_until');
            $table->char('webhook_token_last4', 4)->nullable()->after('webhook_token_hash');
            $table->timestamp('webhook_enabled_at')->nullable()->after('webhook_token_last4');
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('ip', 45)->nullable();
            $table->json('payload')->nullable();
            $table->string('result', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::table('api_integrations', function (Blueprint $table) {
            $table->dropColumn(['webhook_token_hash', 'webhook_token_last4', 'webhook_enabled_at']);
        });
        Schema::dropIfExists('cpe_verifications');
    }
};
