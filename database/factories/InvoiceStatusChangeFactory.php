<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\InvoiceStatusChange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceStatusChange>
 */
class InvoiceStatusChangeFactory extends Factory
{
    /**
     * Primo stato di una fattura: creazione della bozza, senza utente (automatico).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'from_status' => null,
            'to_status' => 'draft',
            'reason' => null,
            'changed_by' => null,
        ];
    }
}
