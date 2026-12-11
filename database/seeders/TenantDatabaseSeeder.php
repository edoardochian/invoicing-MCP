<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Dati demo dentro il database di un tenant: lo usano `php artisan tenants:seed`
 * e `tenants:create --seed` (vedi tenancy.seeder_parameters).
 */
class TenantDatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Dati demo per lo sviluppo. L'ordine conta: le fatture puntano ai clienti
     * e il loro storico agli utenti.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            CustomerSeeder::class,
            InvoiceSeeder::class,
        ]);
    }
}
