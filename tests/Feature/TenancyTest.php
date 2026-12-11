<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Identificazione del tenant dal dominio e separazione dei dati tra aziende.
 * Qui i test partono dal dominio centrale e creano da soli i tenant che servono.
 */
class TenancyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $tenancy = false;

    /**
     * @var list<Tenant>
     */
    private array $createdTenants = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->useDomain('localhost');
    }

    protected function tearDown(): void
    {
        tenancy()->end();

        foreach ($this->createdTenants as $tenant) {
            $tenant->delete();
        }

        parent::tearDown();
    }

    private function makeTenant(string $domain): Tenant
    {
        return $this->createdTenants[] = $this->createTenant($domain);
    }

    public function test_central_domain_shows_the_landing_page(): void
    {
        $this->get('http://localhost/')
            ->assertOk()
            ->assertSee('Fatturazione')
            ->assertDontSee('<div id="app"></div>', false);
    }

    public function test_central_domain_does_not_serve_the_app_or_the_api(): void
    {
        $this->get('http://localhost/invoices')->assertNotFound();
        $this->getJson('http://localhost/api/v1/me')->assertNotFound();
    }

    public function test_unknown_domain_returns_404(): void
    {
        $this->getJson('http://nobody.localhost/api/v1/me')->assertNotFound();
        $this->get('http://nobody.localhost/')->assertNotFound();
    }

    public function test_each_tenant_only_sees_its_own_data(): void
    {
        $acme = $this->makeTenant('acme.localhost');
        $globex = $this->makeTenant('globex.localhost');

        $acme->run(fn () => Customer::factory()->create(['company_name' => 'Cliente di Acme']));
        $globex->run(fn () => Customer::factory()->count(2)->create());

        $acmeUser = $acme->run(fn () => User::factory()->create());
        Sanctum::actingAs($acmeUser);

        $this->getJson('http://acme.localhost/api/v1/customers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.company_name', 'Cliente di Acme');
    }

    /**
     * Ogni tenant ha il suo database, quindi gli id ripartono da 1: lo stesso id
     * deve portare al record del tenant della richiesta, non a quello di un altro.
     */
    public function test_same_id_resolves_to_each_tenants_own_record(): void
    {
        $acme = $this->makeTenant('acme.localhost');
        $globex = $this->makeTenant('globex.localhost');

        $acmeCustomer = $acme->run(fn () => Customer::factory()->create(['company_name' => 'Cliente di Acme']));
        $globexCustomer = $globex->run(fn () => Customer::factory()->create(['company_name' => 'Cliente di Globex']));

        $this->assertSame($acmeCustomer->id, $globexCustomer->id);

        Sanctum::actingAs($globex->run(fn () => User::factory()->create()));

        $this->getJson("http://globex.localhost/api/v1/customers/{$globexCustomer->id}")
            ->assertOk()
            ->assertJsonPath('data.company_name', 'Cliente di Globex');
    }

    public function test_writes_land_only_in_the_current_tenants_database(): void
    {
        $acme = $this->makeTenant('acme.localhost');
        $globex = $this->makeTenant('globex.localhost');

        Sanctum::actingAs($acme->run(fn () => User::factory()->create()));

        $this->postJson('http://acme.localhost/api/v1/customers', [
            'company_name' => 'Nuovo cliente di Acme',
            'vat_number' => '01234567890',
            'address' => 'Via Roma',
            'postal_code' => '20100',
            'city' => 'Milano',
            'province' => 'MI',
        ])->assertCreated();

        $this->assertSame(1, $acme->run(fn () => Customer::count()));
        $this->assertSame(0, $globex->run(fn () => Customer::count()));

        tenancy()->end();

        $this->assertFalse(Schema::hasTable('customers'), 'Il database centrale non deve avere le tabelle dei tenant.');
    }

    public function test_token_of_one_tenant_is_not_valid_on_another(): void
    {
        $acme = $this->makeTenant('acme.localhost');
        $globex = $this->makeTenant('globex.localhost');

        $token = $acme->run(fn () => User::factory()->create()->createToken('test')->plainTextToken);
        $globex->run(fn () => User::factory()->count(3)->create());

        $this->withToken($token)->getJson('http://acme.localhost/api/v1/me')->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('http://globex.localhost/api/v1/me')->assertUnauthorized();
    }

    public function test_create_tenant_command_creates_database_domain_and_demo_data(): void
    {
        $this->artisan('tenants:create', ['id' => 'acme', 'domain' => 'acme.localhost', '--name' => 'Acme Srl', '--seed' => true])
            ->assertSuccessful();

        $tenant = $this->createdTenants[] = Tenant::findOrFail('acme');

        $this->assertSame('Acme Srl', $tenant->name);
        $this->assertDatabaseHas('domains', ['domain' => 'acme.localhost', 'tenant_id' => 'acme']);
        $this->assertSame(5, $tenant->run(fn () => User::count()));
    }

    public function test_create_tenant_command_creates_the_first_admin_who_can_log_in(): void
    {
        $this->artisan('tenants:create', ['id' => 'acme', 'domain' => 'acme.localhost', '--admin-email' => 'Mario@Acme.it', '--admin-name' => 'Mario Rossi'])
            ->expectsOutputToContain('mario@acme.it')
            ->expectsOutputToContain('Salva la password ora')
            ->assertSuccessful();

        $tenant = $this->createdTenants[] = Tenant::findOrFail('acme');
        $admin = $tenant->run(fn () => User::sole()->only(['name', 'email', 'role', 'email_verified_at']));

        $this->assertSame('Mario Rossi', $admin['name']);
        $this->assertSame('mario@acme.it', $admin['email']);
        $this->assertSame(Role::Admin, $admin['role']);
        $this->assertNotNull($admin['email_verified_at']);
    }

    public function test_create_tenant_command_rejects_an_invalid_admin_email(): void
    {
        $this->artisan('tenants:create', ['id' => 'acme', 'domain' => 'acme.localhost', '--admin-email' => 'non-una-email'])
            ->assertFailed();

        $this->assertNull(Tenant::find('acme'));
    }

    public function test_create_tenant_command_rejects_taken_domains_and_invalid_ids(): void
    {
        $this->makeTenant('acme.localhost');

        $this->artisan('tenants:create', ['id' => 'acme2', 'domain' => 'acme.localhost'])->assertFailed();
        $this->artisan('tenants:create', ['id' => 'Not Valid', 'domain' => 'other.localhost'])->assertFailed();

        $this->assertSame(1, Tenant::count());
    }
}
