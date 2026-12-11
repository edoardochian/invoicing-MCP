<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Anagrafica clienti (FatturaElettronicaHeader > CessionarioCommittente).
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();

            // Anagrafica: Denominazione per le aziende, Nome + Cognome per le persone fisiche.
            $table->string('company_name', 80)->nullable();
            $table->string('first_name', 60)->nullable();
            $table->string('last_name', 60)->nullable();

            // IdFiscaleIVA (IdPaese + IdCodice) e CodiceFiscale: almeno uno dei due è obbligatorio.
            $table->char('vat_country', 2)->default('IT');
            $table->string('vat_number', 28)->nullable();
            $table->string('tax_code', 16)->nullable();

            // Recapito SDI: CodiceDestinatario (7 caratteri, "0000000" se si usa la PEC o per i privati).
            $table->string('sdi_code', 7)->nullable();
            $table->string('pec', 255)->nullable();

            // Sede.
            $table->string('address', 60);
            $table->string('street_number', 8)->nullable();
            $table->string('postal_code', 5);
            $table->string('city', 60);
            $table->char('province', 2)->nullable();
            $table->char('country', 2)->default('IT');

            $table->timestamps();

            $table->unique(['vat_country', 'vat_number']);
            $table->index('tax_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
