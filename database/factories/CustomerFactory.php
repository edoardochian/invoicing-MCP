<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Azienda italiana con partita IVA e codice destinatario SDI.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $vatNumber = fake()->unique()->numerify('###########');

        return [
            'company_name' => fake('it_IT')->company(),
            'first_name' => null,
            'last_name' => null,
            'vat_country' => 'IT',
            'vat_number' => $vatNumber,
            'tax_code' => $vatNumber,
            'sdi_code' => strtoupper(fake()->bothify('???????')),
            'pec' => null,
            'address' => fake('it_IT')->streetName(),
            'street_number' => (string) fake()->numberBetween(1, 200),
            'postal_code' => fake()->numerify('#####'),
            'city' => fake('it_IT')->city(),
            'province' => fake('it_IT')->stateAbbr(),
            'country' => 'IT',
        ];
    }

    /**
     * Persona fisica (privato): nome e cognome, solo codice fiscale, fattura recapitata
     * nel cassetto fiscale (codice destinatario "0000000").
     */
    public function person(): static
    {
        return $this->state(fn (array $attributes): array => [
            'company_name' => null,
            'first_name' => fake('it_IT')->firstName(),
            'last_name' => fake('it_IT')->lastName(),
            'vat_number' => null,
            'tax_code' => strtoupper(fake()->bothify('??????##?##?###?')),
            'sdi_code' => '0000000',
        ]);
    }

    /**
     * Cliente che riceve le fatture via PEC invece che con il codice destinatario.
     */
    public function withPec(): static
    {
        return $this->state(fn (array $attributes): array => [
            'sdi_code' => '0000000',
            'pec' => fake()->unique()->userName().'@pec.it',
        ]);
    }
}
