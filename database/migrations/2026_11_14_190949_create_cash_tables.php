<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Caja (docs/analisis/04 §5.7, 07 §5). Una sola sesión abierta por caja
     * y por usuario: además del bloqueo en la aplicación, lo garantizan dos
     * columnas generadas con índice único (NULL cuando la sesión está cerrada).
     */
    public function up(): void
    {
        Schema::create('cash_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('establishment_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_register_id')->constrained()->restrictOnDelete();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('opened_at');
            $table->decimal('opening_amount', 14, 2);
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->decimal('expected_cash', 14, 2)->nullable();
            $table->decimal('counted_cash', 14, 2)->nullable();
            $table->decimal('difference', 14, 2)->nullable();
            $table->string('difference_reason', 500)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 20)->default('abierta');
            $table->timestamps();

            $table->unsignedBigInteger('open_register_marker')->nullable()
                ->storedAs("case when status = 'abierta' then cash_register_id end");
            $table->unsignedBigInteger('open_user_marker')->nullable()
                ->storedAs("case when status = 'abierta' then opened_by end");

            $table->unique('open_register_marker');
            $table->unique('open_user_marker');
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'opened_at']);
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            // Con signo: positivo ingresa, negativo egresa.
            $table->decimal('amount', 14, 2);
            $table->string('concept', 255);
            $table->nullableMorphs('source');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['cash_session_id', 'type']);
        });

        Schema::create('cash_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_session_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 10); // apertura | cierre
            $table->decimal('denomination', 8, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('subtotal', 14, 2);
            $table->timestamps();

            $table->index(['cash_session_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_counts');
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_sessions');
        Schema::dropIfExists('cash_registers');
    }
};
