<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TokenApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_list_tokens(): void
    {
        $this->getJson(route('v1.tokens.index'))->assertUnauthorized();
    }

    public function test_index_lists_only_own_tokens_and_marks_the_current_one(): void
    {
        $user = User::factory()->create();
        $laptopToken = $user->createToken('laptop')->plainTextToken;
        $user->createToken('phone');
        User::factory()->create()->createToken('altro utente');

        $response = $this->withToken($laptopToken)->getJson(route('v1.tokens.index'));

        $response->assertOk()->assertJsonCount(2, 'data');

        $tokens = collect($response->json('data'))->keyBy('name');
        $this->assertTrue($tokens['laptop']['is_current']);
        $this->assertFalse($tokens['phone']['is_current']);
        $this->assertArrayNotHasKey('token', $tokens['laptop']);
    }

    public function test_a_user_can_revoke_another_of_their_devices(): void
    {
        $user = User::factory()->create();
        $laptopToken = $user->createToken('laptop')->plainTextToken;
        $phoneToken = $user->createToken('phone')->accessToken;

        $this->withToken($laptopToken)
            ->deleteJson(route('v1.tokens.destroy', $phoneToken->id))
            ->assertNoContent();

        $this->assertSame(['laptop'], $user->tokens()->pluck('name')->all());
    }

    public function test_a_user_cannot_revoke_tokens_of_someone_else(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('laptop')->plainTextToken;
        $foreignToken = User::factory()->create()->createToken('altro utente')->accessToken;

        $this->withToken($token)
            ->deleteJson(route('v1.tokens.destroy', $foreignToken->id))
            ->assertNotFound();

        $this->assertModelExists($foreignToken);
    }
}
