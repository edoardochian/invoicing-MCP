<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Righe della fattura (DatiBeniServizi > DettaglioLinee).
     */
    public function up(): void
    {
        Schema::create('invoice_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();

            $table->unsignedSmallInteger('line_number');
            $table->text('description');

            // Quantità e prezzo unitario ammettono più decimali del totale.
            $table->decimal('quantity', 15, 4)->default(1);
            $table->string('unit_of_measure', 10)->nullable();
            $table->decimal('unit_price', 15, 4);
            $table->decimal('discount_percentage', 5, 2)->nullable();
            $table->decimal('total_price', 15, 2);

            $table->decimal('vat_rate', 5, 2);
            // Natura (N1..N7): obbligatoria quando l'aliquota IVA è 0.
            $table->string('vat_nature', 4)->nullable();

            $table->timestamps();

            $table->unique(['invoice_id', 'line_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_details');
    }
};
