<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Notas de crédito y débito (docs/analisis/08 F21–F22): documento
     * afectado, motivo (cat. 09/10), efectos aplicados al aceptarse y
     * devolución de dinero. Los ítems se enlazan al producto y al ítem del
     * documento afectado para controlar las cantidades devueltas.
     */
    public function up(): void
    {
        Schema::table('electronic_documents', function (Blueprint $table) {
            $table->foreignId('related_document_id')->nullable()->after('source_id')
                ->constrained('electronic_documents')->restrictOnDelete();
            $table->char('reason_code', 2)->nullable()->after('related_document_id');
            $table->string('reason_description', 250)->nullable()->after('reason_code');
            $table->string('refund_mode', 20)->nullable()->after('reason_description');
            $table->string('refund_status', 20)->nullable()->after('refund_mode');
            $table->decimal('refund_amount', 14, 2)->nullable()->after('refund_status');
            $table->timestamp('effects_applied_at')->nullable()->after('accepted_at');
        });

        Schema::table('electronic_document_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('electronic_document_id')->constrained()->nullOnDelete();
            $table->foreignId('source_item_id')->nullable()->after('product_id')
                ->constrained('electronic_document_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('electronic_document_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_item_id');
            $table->dropConstrainedForeignId('product_id');
        });

        Schema::table('electronic_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('related_document_id');
            $table->dropColumn(['reason_code', 'reason_description', 'refund_mode', 'refund_status', 'refund_amount', 'effects_applied_at']);
        });
    }
};
