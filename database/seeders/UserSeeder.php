<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Utenti demo, uno per ruolo e più. Tutti hanno password "password".
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->admin()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $roles = [
            'Giulia Rossi' => Role::Admin,
            'Marco Bianchi' => Role::Operator,
            'Sara Esposito' => Role::Operator,
            'Luca Ferrari' => Role::Viewer,
        ];

        foreach ($roles as $name => $role) {
            User::factory()->create([
                'name' => $name,
                'email' => str($name)->lower()->replace(' ', '.').'@example.com',
                'role' => $role,
            ]);
        }
    }
}
