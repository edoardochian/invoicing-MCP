<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * La griglia dei permessi vista dall'API: per ogni ruolo e ogni azione,
 * la richiesta passa l'autorizzazione oppure risponde 403.
 */
class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Una riga per azione: metodo, rotta, status atteso se il ruolo è autorizzato, ruoli autorizzati.
     *
     * Le richieste di scrittura partono vuote: chi è autorizzato arriva alla validazione (422),
     * chi non lo è si ferma prima (403). Così si prova l'autorizzazione e niente altro.
     *
     * @return array<string, array{string, string, int, list<Role>}>
     */
    private static function actions(): array
    {
        return [
            'vedere i clienti' => ['GET', 'customers', 200, [Role::Admin, Role::Operator, Role::Viewer]],
            'creare un cliente' => ['POST', 'customers', 422, [Role::Admin, Role::Operator]],
            'modificare un cliente' => ['PUT', 'customers/{customer}', 422, [Role::Admin, Role::Operator]],
            'eliminare un cliente' => ['DELETE', 'customers/{customer}', 204, [Role::Admin, Role::Operator]],
            'vedere le fatture' => ['GET', 'invoices/{draft}', 200, [Role::Admin, Role::Operator, Role::Viewer]],
            'creare una fattura' => ['POST', 'invoices', 422, [Role::Admin, Role::Operator]],
            'aggiungere una riga' => ['POST', 'invoices/{draft}/details', 422, [Role::Admin, Role::Operator]],
            'eliminare una bozza' => ['DELETE', 'invoices/{draft}', 204, [Role::Admin, Role::Operator]],
            'emettere una fattura' => ['POST', 'invoices/{draft}/issue', 200, [Role::Admin, Role::Operator]],
            'cambiare stato' => ['POST', 'invoices/{issued}/status', 422, [Role::Admin, Role::Operator]],
            'registrare un esito SDI' => ['POST', 'invoices/{issued}/sdi-status', 422, [Role::Admin]],
            'vedere gli utenti' => ['GET', 'users', 200, [Role::Admin]],
            'vedere un collega' => ['GET', 'users/{colleague}', 200, [Role::Admin]],
            'creare un utente' => ['POST', 'users', 422, [Role::Admin]],
            'modificare un collega' => ['PATCH', 'users/{colleague}', 200, [Role::Admin]],
            'eliminare un collega' => ['DELETE', 'users/{colleague}', 204, [Role::Admin]],
        ];
    }

    /**
     * @return iterable<string, array{Role, string, string, int}>
     */
    public static function roleActions(): iterable
    {
        foreach (self::actions() as $action => [$method, $uri, $allowedStatus, $allowedRoles]) {
            foreach (Role::cases() as $role) {
                $expectedStatus = in_array($role, $allowedRoles, true) ? $allowedStatus : 403;

                yield "{$role->value} → {$action}" => [$role, $method, $uri, $expectedStatus];
            }
        }
    }

    #[DataProvider('roleActions')]
    public function test_each_role_can_do_only_what_the_grid_allows(Role $role, string $method, string $uri, int $expectedStatus): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => $role]));

        $placeholders = [
            '{customer}' => Customer::factory()->create()->id,
            '{draft}' => Invoice::factory()->create()->id,
            '{issued}' => Invoice::factory()->issued()->create()->id,
            '{colleague}' => User::factory()->create()->id,
        ];

        $this->json($method, '/api/v1/'.strtr($uri, $placeholders))->assertStatus($expectedStatus);
    }

    public function test_me_exposes_role_and_permissions(): void
    {
        Sanctum::actingAs(User::factory()->viewer()->create());

        $this->getJson(route('v1.me'))
            ->assertOk()
            ->assertJsonPath('data.role', 'viewer')
            ->assertJsonPath('data.role_label', 'Sola lettura')
            ->assertJsonPath('data.permissions', [Permission::ViewCustomers->value, Permission::ViewInvoices->value]);
    }

    public function test_every_role_can_still_manage_their_own_account(): void
    {
        $viewer = User::factory()->viewer()->create();
        Sanctum::actingAs($viewer);

        $this->getJson(route('v1.users.show', $viewer))->assertOk();
        $this->patchJson(route('v1.users.update', $viewer), ['name' => 'Nuovo nome'])->assertOk();
        $this->deleteJson(route('v1.users.destroy', $viewer))->assertNoContent();
    }

    public function test_new_users_are_operators_unless_a_role_is_given(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $payload = ['password' => 'password-sicura-123', 'password_confirmation' => 'password-sicura-123'];

        $this->postJson(route('v1.users.store'), [...$payload, 'name' => 'Senza ruolo', 'email' => 'a@example.com'])
            ->assertCreated()
            ->assertJsonPath('data.role', 'operator');

        $this->postJson(route('v1.users.store'), [...$payload, 'name' => 'Lettore', 'email' => 'b@example.com', 'role' => 'viewer'])
            ->assertCreated()
            ->assertJsonPath('data.role', 'viewer');

        $this->postJson(route('v1.users.store'), [...$payload, 'name' => 'Boh', 'email' => 'c@example.com', 'role' => 'superuser'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
    }

    public function test_an_admin_can_change_a_colleagues_role(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $colleague = User::factory()->operator()->create();

        $this->patchJson(route('v1.users.update', $colleague), ['role' => 'admin'])
            ->assertOk()
            ->assertJsonPath('data.role', 'admin');

        $this->assertSame(Role::Admin, $colleague->fresh()->role);
    }

    public function test_nobody_can_promote_themselves_without_users_manage(): void
    {
        $operator = User::factory()->operator()->create();
        Sanctum::actingAs($operator);

        $this->patchJson(route('v1.users.update', $operator), ['role' => 'admin'])->assertForbidden();

        $this->assertSame(Role::Operator, $operator->fresh()->role);
    }

    public function test_the_last_admin_cannot_be_demoted_or_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $this->patchJson(route('v1.users.update', $admin), ['role' => 'operator'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);

        $this->deleteJson(route('v1.users.destroy', $admin))->assertForbidden();

        $this->assertSame(Role::Admin, $admin->fresh()->role);
    }

    public function test_an_admin_can_step_down_when_another_admin_exists(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $this->patchJson(route('v1.users.update', $admin), ['role' => 'operator'])
            ->assertOk()
            ->assertJsonPath('data.role', 'operator');
    }

    public function test_the_role_cannot_be_mass_assigned(): void
    {
        $user = new User(['name' => 'Mario', 'email' => 'mario@example.com', 'password' => 'x', 'role' => 'admin']);

        $this->assertSame(Role::Operator, $user->role);
    }
}
