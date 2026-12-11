<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Database\Seeders\TenantDatabaseSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * Registra una nuova azienda: crea il tenant, il suo database (con le migration) e il dominio.
 *
 * Esempio: php artisan tenants:create acme acme.localhost --name="Acme Srl" --seed
 */
#[Signature('tenants:create
    {id : Identificativo breve, minuscolo (es. acme): il database si chiamerà "tenant" + id}
    {domain : Dominio da cui si accede (es. acme.localhost)}
    {--name= : Ragione sociale (di default l\'id)}
    {--seed : Riempie il database con i dati demo}')]
#[Description('Crea un tenant con il suo database e il suo dominio')]
class CreateTenant extends Command
{
    public function handle(): int
    {
        $validator = Validator::make(
            ['id' => $this->argument('id'), 'domain' => $this->argument('domain')],
            [
                'id' => ['required', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'max:40', 'unique:'.Tenant::class.',id'],
                'domain' => ['required', 'string', 'max:255', 'unique:'.Domain::class.',domain'],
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

        return self::SUCCESS;
    }
}
