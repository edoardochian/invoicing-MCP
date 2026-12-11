<?php

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * Fattura in bozza: senza numero né data di emissione.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $taxableAmount = fake()->randomFloat(2, 50, 5000);
        $vatAmount = round($taxableAmount * 0.22, 2);

        return [
            'customer_id' => Customer::factory(),
            'document_type' => 'TD01',
            'fiscal_year' => null,
            'number' => null,
            'issue_date' => null,
            'due_date' => null,
            'currency' => 'EUR',
            'taxable_amount' => $taxableAmount,
            'vat_amount' => $vatAmount,
            'total_amount' => round($taxableAmount + $vatAmount, 2),
            'status' => InvoiceStatus::Draft,
            'notes' => null,
        ];
    }

    /**
     * Fattura emessa, con numero, anno e date valorizzati.
     */
    public function issued(): static
    {
        return $this->state(function (array $attributes): array {
            $issueDate = fake()->dateTimeBetween('-1 year');

            return [
                'fiscal_year' => (int) $issueDate->format('Y'),
                'number' => (string) fake()->unique()->numberBetween(1, 99999),
                'issue_date' => $issueDate,
                'due_date' => (clone $issueDate)->modify('+30 days'),
                'status' => InvoiceStatus::Issued,
            ];
        });
    }

    /**
     * Nota di credito.
     */
    public function creditNote(): static
    {
        return $this->state(fn (array $attributes): array => [
            'document_type' => 'TD04',
        ]);
    }
}
