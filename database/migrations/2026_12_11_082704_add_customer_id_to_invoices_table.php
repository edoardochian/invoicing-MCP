<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Collega la fattura al cliente.
 *
 * La colonna è nullable perché le fatture già presenti non hanno un cliente: l'obbligo
 * lo impongono la validazione (bozze) e la InvoicePolicy (emissione).
 * restrictOnDelete: un cliente con fatture non si cancella, nemmeno per errore.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
