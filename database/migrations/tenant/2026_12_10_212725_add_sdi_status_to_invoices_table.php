<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Secondo asse di stato: l'esito della trasmissione allo SDI.
 *
 * Oltre allo schema converte i dati: "inviata" e "visualizzata" non sono più stati
 * del ciclo di vita ma della trasmissione, e alcuni vecchi stati non esistono più.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('sdi_status', 30)->nullable()->after('status')->index();
        });

        Schema::table('invoice_statuses', function (Blueprint $table) {
            $table->string('field', 20)->default('status')->after('invoice_id');
        });

        DB::table('invoices')->whereIn('status', ['sent', 'viewed'])->update(['status' => 'issued', 'sdi_status' => 'sent']);
        DB::table('invoices')->whereIn('status', ['pending_approval', 'approved'])->update(['status' => 'draft']);
        DB::table('invoices')->where('status', 'cancelled')->update(['status' => 'credited']);
    }

    public function down(): void
    {
        Schema::table('invoice_statuses', function (Blueprint $table) {
            $table->dropColumn('field');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['sdi_status']);
            $table->dropColumn('sdi_status');
        });
    }
};
