<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\InvoiceDetail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceDetail>
 */
class InvoiceDetailFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 10);
        $unitPrice = fake()->randomFloat(2, 10, 500);

        return [
            'invoice_id' => Invoice::factory(),
            'line_number' => fake()->unique()->numberBetween(1, 9999),
            'description' => fake()->sentence(),
            'quantity' => $quantity,
            'unit_of_measure' => 'pz',
            'unit_price' => $unitPrice,
            'discount_percentage' => null,
            'total_price' => round($quantity * $unitPrice, 2),
            'vat_rate' => 22,
            'vat_nature' => null,
        ];
    }

    /**
     * Riga esente IVA: aliquota 0 con natura obbligatoria.
     */
    public function vatExempt(string $nature = 'N4'): static
    {
        return $this->state(fn (array $attributes): array => [
            'vat_rate' => 0,
            'vat_nature' => $nature,
        ]);
    }
}
