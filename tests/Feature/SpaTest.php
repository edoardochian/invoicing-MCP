<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SpaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_frontend_urls_serve_the_vue_application(): void
    {
        foreach (['/', '/login', '/invoices', '/invoices/5/edit'] as $url) {
            $this->get($url)->assertOk()->assertSee('<div id="app"></div>', false);
        }
    }

    /**
     * Con le sessioni su database la sessione deve aprirsi sul database del tenant:
     * qui la tenancy parte spenta e la attiva solo il middleware, come in una richiesta vera.
     */
    public function test_database_sessions_are_stored_in_the_tenant_database(): void
    {
        config(['session.driver' => 'database']);
        tenancy()->end();

        $this->get('/invoices')->assertOk();

        $this->assertSame(1, $this->tenant->run(fn () => DB::table('sessions')->count()));
    }

    public function test_api_urls_are_not_served_by_the_spa(): void
    {
        $this->get('/api/v1/unknown')->assertNotFound();
    }

    public function test_unauthenticated_api_call_returns_401_even_without_json_accept_header(): void
    {
        $this->get('/api/v1/me')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }
}
