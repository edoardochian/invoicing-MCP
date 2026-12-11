<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_users(): void
    {
        $this->getJson(route('v1.users.index'))->assertUnauthorized();
        $this->postJson(route('v1.users.store'), [])->assertUnauthorized();
    }

    public function test_index_lists_users_alphabetically_without_secrets(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create(['name' => 'Marco']));
        User::factory()->create(['name' => 'Anna']);

        $this->getJson(route('v1.users.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Anna')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonMissingPath('data.0.password')
            ->assertJsonMissingPath('data.0.remember_token');
    }

    public function test_show_returns_a_user(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $colleague = User::factory()->create();

        $this->getJson(route('v1.users.show', $colleague))
            ->assertOk()
            ->assertJsonPath('data.email', $colleague->email);
    }

    public function test_store_creates_a_user_with_a_hashed_password(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $response = $this->postJson(route('v1.users.store'), [
            'name' => 'Giulia Rossi',
            'email' => 'giulia@example.com',
            'password' => 'una-password-lunga',
            'password_confirmation' => 'una-password-lunga',
            'email_verified_at' => now()->toIso8601String(),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'giulia@example.com')
            ->assertJsonPath('data.email_verified_at', null)
            ->assertJsonMissingPath('data.password');

        $user = User::query()->where('email', 'giulia@example.com')->sole();
        $this->assertNotSame('una-password-lunga', $user->password);
        $this->assertTrue(Hash::check('una-password-lunga', $user->password));
    }

    public function test_store_validates_the_user(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create(['email' => 'preso@example.com']));

        $this->postJson(route('v1.users.store'), [
            'name' => '',
            'email' => 'preso@example.com',
            'password' => 'corta',
            'password_confirmation' => 'diversa',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_user_can_update_their_own_name(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->patchJson(route('v1.users.update', $user), ['name' => 'Nuovo Nome'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nuovo Nome')
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_changing_email_requires_a_new_verification(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->patchJson(route('v1.users.update', $user), ['email' => 'nuova@example.com'])
            ->assertOk()
            ->assertJsonPath('data.email', 'nuova@example.com')
            ->assertJsonPath('data.email_verified_at', null);
    }

    public function test_changing_password_requires_the_current_one(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $newPassword = ['password' => 'nuova-password-lunga', 'password_confirmation' => 'nuova-password-lunga'];

        $this->patchJson(route('v1.users.update', $user), $newPassword)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);

        $this->patchJson(route('v1.users.update', $user), [...$newPassword, 'current_password' => 'sbagliata'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);

        $this->patchJson(route('v1.users.update', $user), [...$newPassword, 'current_password' => 'password'])
            ->assertOk();

        $this->assertTrue(Hash::check('nuova-password-lunga', $user->fresh()->password));
    }

    public function test_a_user_cannot_update_someone_else(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $colleague = User::factory()->create(['name' => 'Originale']);

        $this->patchJson(route('v1.users.update', $colleague), ['name' => 'Hackerato'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Il tuo ruolo (Operatore) non consente questa operazione.');

        $this->assertSame('Originale', $colleague->fresh()->name);
    }

    public function test_a_user_can_delete_their_own_account_keeping_the_invoice_history(): void
    {
        $user = User::factory()->create();
        $user->createToken('laptop');
        $statusChange = Invoice::factory()->create()->statusHistory()->create([
            'to_status' => 'draft',
            'changed_by' => $user->id,
        ]);
        Sanctum::actingAs($user);

        $this->deleteJson(route('v1.users.destroy', $user))->assertNoContent();

        $this->assertModelMissing($user);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertNull($statusChange->fresh()->changed_by);
    }

    public function test_a_user_cannot_delete_someone_else(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $colleague = User::factory()->create();

        $this->deleteJson(route('v1.users.destroy', $colleague))
            ->assertForbidden()
            ->assertJsonPath('message', 'Il tuo ruolo (Operatore) non consente questa operazione.');

        $this->assertModelExists($colleague);
    }
}
