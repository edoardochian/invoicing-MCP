<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

/**
 * Clienti demo: per lo più aziende, alcune raggiungibili via PEC, e qualche privato.
 */
class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        Customer::factory()->count(6)->create();
        Customer::factory()->withPec()->count(2)->create();
        Customer::factory()->person()->count(2)->create();
    }
}
