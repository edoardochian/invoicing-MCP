<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\InvoiceStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceStatus>
 */
class InvoiceStatusFactory extends Factory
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
