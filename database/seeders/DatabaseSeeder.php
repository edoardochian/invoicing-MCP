<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Dati demo per lo sviluppo. L'ordine conta: lo storico delle fatture punta agli utenti.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            InvoiceSeeder::class,
        ]);
    }
}
