<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_a_bearer_token_and_stores_only_its_hash(): void
    {
        $user = User::factory()->create(['email' => 'mario@example.com']);

        $response = $this->postJson(route('v1.login'), [
            'email' => 'mario@example.com',
            'password' => 'password',
            'device_name' => 'Postman',
        ]);

        $response->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('user.password');

        $plainTextToken = $response->json('token');
        $storedToken = PersonalAccessToken::findToken($plainTextToken);

        $this->assertTrue($storedToken->tokenable->is($user));
        $this->assertSame('Postman', $storedToken->name);
        $this->assertNotNull($storedToken->expires_at);
        $this->assertStringNotContainsString($storedToken->token, $plainTextToken);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create(['email' => 'mario@example.com']);

        $this->postJson(route('v1.login'), ['email' => 'mario@example.com', 'password' => 'sbagliata'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['email' => 'mario@example.com']);

        foreach (range(1, 5) as $attempt) {
            $this->postJson(route('v1.login'), ['email' => 'mario@example.com', 'password' => 'sbagliata'])
                ->assertUnprocessable();
        }

        $this->postJson(route('v1.login'), ['email' => 'mario@example.com', 'password' => 'password'])
            ->assertTooManyRequests();
    }

    public function test_me_returns_the_token_owner(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson(route('v1.me'))
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_me_requires_a_token(): void
    {
        $this->getJson(route('v1.me'))->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $laptopToken = $user->createToken('laptop')->plainTextToken;
        $user->createToken('phone');

        $this->withToken($laptopToken)->postJson(route('v1.logout'))->assertNoContent();

        $this->assertSame(['phone'], $user->tokens()->pluck('name')->all());

        $this->app['auth']->forgetGuards();

        $this->withToken($laptopToken)->getJson(route('v1.me'))->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('old', ['*'], now()->subMinute())->plainTextToken;

        $this->withToken($token)->getJson(route('v1.me'))->assertUnauthorized();
    }
}
