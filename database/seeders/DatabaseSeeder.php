<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Seeder del database centrale: crea l'azienda demo, raggiungibile su demo.localhost.
 *
 * La creazione del tenant crea e migra anche il suo database; poi lo riempiamo
 * con i dati demo eseguendo il TenantDatabaseSeeder "dentro" il tenant.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::create(['id' => 'demo', 'name' => 'Azienda Demo Srl']);
        $tenant->domains()->create(['domain' => 'demo.localhost']);

        $tenant->run(fn () => $this->call(TenantDatabaseSeeder::class));
    }
}
