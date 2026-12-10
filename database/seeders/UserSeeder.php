<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Utenti demo. Tutti hanno password "password".
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        foreach (['Giulia Rossi', 'Marco Bianchi', 'Sara Esposito', 'Luca Ferrari'] as $name) {
            User::factory()->create([
                'name' => $name,
                'email' => str($name)->lower()->replace(' ', '.').'@example.com',
            ]);
        }
    }
}
