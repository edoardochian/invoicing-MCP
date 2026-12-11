<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\TenantDatabaseSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * Registra una nuova azienda: crea il tenant, il suo database (con le migration) e il dominio.
 * Con --admin-email crea anche il primo amministratore, senza il quale nessuno può entrare:
 * la password è generata a caso e mostrata una volta sola.
 *
 * Esempio: php artisan tenants:create acme acme.localhost --name="Acme Srl" --admin-email=mario@acme.it
 */
#[Signature('tenants:create
    {id : Identificativo breve, minuscolo (es. acme): il database si chiamerà "tenant" + id}
    {domain : Dominio da cui si accede (es. acme.localhost)}
    {--name= : Ragione sociale (di default l\'id)}
    {--seed : Riempie il database con i dati demo}
    {--admin-email= : Email del primo amministratore}
    {--admin-name=Amministratore : Nome del primo amministratore}')]
#[Description('Crea un tenant con il suo database e il suo dominio')]
class CreateTenant extends Command
{
    public function handle(): int
    {
        $validator = Validator::make(
            ['id' => $this->argument('id'), 'domain' => $this->argument('domain'), 'admin_email' => $this->option('admin-email')],
            [
                'id' => ['required', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'max:40', 'unique:'.Tenant::class.',id'],
                'domain' => ['required', 'string', 'max:255', 'unique:'.Domain::class.',domain'],
                'admin_email' => ['nullable', 'email', 'max:255'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $tenant = Tenant::create([
            'id' => $this->argument('id'),
            'name' => $this->option('name') ?? $this->argument('id'),
        ]);
        $tenant->domains()->create(['domain' => $this->argument('domain')]);

        if ($this->option('seed')) {
            $tenant->run(fn () => $this->call('db:seed', ['--class' => TenantDatabaseSeeder::class, '--force' => true]));
        }

        $this->components->info("Tenant [{$tenant->id}] creato: http://{$this->argument('domain')}");

        if ($this->option('admin-email')) {
            $password = Str::password(16, symbols: false);

            $tenant->run(function () use ($password): void {
                $admin = new User([
                    'name' => $this->option('admin-name'),
                    'email' => Str::lower($this->option('admin-email')),
                    'password' => $password,
                ]);
                $admin->role = Role::Admin;
                $admin->email_verified_at = now();
                $admin->save();
            });

            $this->components->twoColumnDetail('Amministratore', Str::lower($this->option('admin-email')));
            $this->components->twoColumnDetail('Password', $password);
            $this->components->warn('Salva la password ora: non verrà mostrata di nuovo.');
        }

        return self::SUCCESS;
    }
}
