<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Storico dei cambi di stato: ogni riga è una transizione, mai modificata.
     */
    public function up(): void
    {
        Schema::create('invoice_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();

            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('reason')->nullable();

            // Chi ha fatto il cambio; null se automatico (es. notifica SDI, job scadenze).
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();

            // Solo created_at: un record di log non si aggiorna.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['invoice_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_statuses');
    }
};
