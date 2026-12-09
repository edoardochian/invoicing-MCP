<?php

namespace Tests\Feature;

use Tests\TestCase;

class SpaTest extends TestCase
{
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

    public function test_api_urls_are_not_served_by_the_spa(): void
    {
        $this->get('/api/v1/unknown')->assertNotFound();
    }

    public function test_unauthenticated_api_call_returns_401_even_without_json_accept_header(): void
    {
        $this->get('/api/v1/me')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }
}
