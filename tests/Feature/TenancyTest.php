<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_create_tenant_command_rejects_taken_domains_and_invalid_ids(): void
    {
        $this->makeTenant('acme.localhost');

        $this->artisan('tenants:create', ['id' => 'acme2', 'domain' => 'acme.localhost'])->assertFailed();
        $this->artisan('tenants:create', ['id' => 'Not Valid', 'domain' => 'other.localhost'])->assertFailed();

        $this->assertSame(1, Tenant::count());
    }
}
