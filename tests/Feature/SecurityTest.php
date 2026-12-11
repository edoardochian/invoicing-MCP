<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Difese trasversali: header di sicurezza, limiti di frequenza, login a tempo costante, debug in produzione.
 */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_spa_sends_a_nonce_based_content_security_policy(): void
    {
        $this->withoutVite();

        $response = $this->get(route('spa'))->assertOk();

        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([^']+)'/", $policy);
        preg_match("/'nonce-([^']+)'/", $policy, $matches);

        $this->assertStringContainsString('<script nonce="'.$matches[1].'">', $response->getContent());
        $this->assertStringNotContainsString("'unsafe-inline'", str($policy)->after('script-src')->before(';')->value());
        $this->assertStringContainsString("object-src 'none'", $policy);
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->withoutVite();

        $this->get('https://'.self::TENANT_DOMAIN.'/')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_login_is_limited_per_ip_across_different_emails(): void
    {
        foreach (range(1, 20) as $attempt) {
            $this->postJson(route('v1.login'), ['email' => "utente{$attempt}@example.com", 'password' => 'a-caso'])
                ->assertUnprocessable();
        }

        $this->postJson(route('v1.login'), ['email' => 'altro@example.com', 'password' => 'a-caso'])
            ->assertTooManyRequests();
    }

    public function test_the_api_is_rate_limited_per_user(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson(route('v1.me'))
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', 120);
    }

    public function test_login_checks_a_password_even_when_the_email_does_not_exist(): void
    {
        Hash::partialMock()->shouldReceive('check')->once()->andReturnFalse();

        $this->postJson(route('v1.login'), ['email' => 'nessuno@example.com', 'password' => 'a-caso'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_debug_mode_is_always_off_in_production(): void
    {
        $previous = [$_ENV['APP_ENV'] ?? null, $_ENV['APP_DEBUG'] ?? null, $_SERVER['APP_ENV'] ?? null, $_SERVER['APP_DEBUG'] ?? null];

        try {
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
            $_ENV['APP_DEBUG'] = $_SERVER['APP_DEBUG'] = 'true';
            $this->assertFalse((require config_path('app.php'))['debug']);

            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'local';
            $this->assertTrue((require config_path('app.php'))['debug']);
        } finally {
            [$_ENV['APP_ENV'], $_ENV['APP_DEBUG'], $_SERVER['APP_ENV'], $_SERVER['APP_DEBUG']] = $previous;
        }
    }
}
