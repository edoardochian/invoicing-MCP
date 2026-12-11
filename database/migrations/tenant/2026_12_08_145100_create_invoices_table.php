<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Testata della fattura (FatturaElettronicaBody > DatiGenerali).
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();

            // TipoDocumento SDI: TD01 fattura, TD04 nota di credito, TD05 nota di debito, ...
            $table->string('document_type', 4)->default('TD01');

            // Numero e anno vengono assegnati all'emissione: in bozza sono null.
            $table->unsignedSmallInteger('fiscal_year')->nullable();
            $table->string('number', 20)->nullable();
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();

            $table->char('currency', 3)->default('EUR');

            $table->decimal('taxable_amount', 15, 2)->default(0);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);

            // Stato corrente (copia dell'ultimo record in invoice_statuses, per query veloci).
            $table->string('status', 30)->default('draft')->index();

            // Dati restituiti dallo SDI dopo l'invio.
            $table->string('sdi_identifier', 50)->nullable();
            $table->string('sdi_filename', 50)->nullable();

            $table->text('notes')->nullable();
            $table->timestamps();

            // Numerazione progressiva univoca per anno.
            $table->unique(['fiscal_year', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
