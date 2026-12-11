<?php

namespace Tests;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\URL;

abstract class TestCase extends BaseTestCase
{
    /**
     * Dominio del tenant di test: le richieste HTTP e route() puntano qui.
     */
    protected const TENANT_DOMAIN = 'test.localhost';

    /**
     * Di default ogni test gira dentro un tenant. I test del dominio centrale lo mettono a false.
     */
    protected bool $tenancy = true;

    protected ?Tenant $tenant = null;

    /**
     * Crea un tenant con un id unico: stancl/tenancy gli crea un database SQLite tutto suo
     * (un file in database/) e lancia le migration di database/migrations/tenant.
     * Il database centrale invece resta quello in memoria gestito da RefreshDatabase.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if ($this->tenancy) {
            $this->tenant = $this->createTenant(self::TENANT_DOMAIN);

            tenancy()->initialize($this->tenant);

            $this->useDomain(self::TENANT_DOMAIN);
        }
    }

    /**
     * Chiude la tenancy ed elimina il tenant, e con lui il file del suo database.
     */
    protected function tearDown(): void
    {
        if ($this->tenant !== null) {
            tenancy()->end();
            $this->tenant->delete();
            $this->tenant = null;
        }

        parent::tearDown();
    }

    protected function createTenant(string $domain): Tenant
    {
        $tenant = Tenant::create(['id' => 'test'.str()->lower(str()->random(12)), 'name' => 'Azienda di test']);
        $tenant->domains()->create(['domain' => $domain]);

        return $tenant;
    }

    /**
     * Fa partire le richieste dei test (getJson, route()...) dal dominio indicato.
     */
    protected function useDomain(string $domain): void
    {
        config(['app.url' => "http://{$domain}"]);
        URL::forceRootUrl("http://{$domain}");
    }
}
