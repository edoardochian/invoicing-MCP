<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function companyPayload(): array
    {
        return [
            'company_name' => 'Rossi Srl',
            'vat_number' => '01234567890',
            'tax_code' => '01234567890',
            'sdi_code' => 'abc1234',
            'address' => 'Via Roma',
            'street_number' => '10',
            'postal_code' => '20121',
            'city' => 'Milano',
            'province' => 'mi',
        ];
    }

    public function test_guests_cannot_access_customers(): void
    {
        $this->getJson(route('v1.customers.index'))->assertUnauthorized();
    }

    public function test_index_is_alphabetical_with_invoice_count(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $zeta = Customer::factory()->create(['company_name' => 'Zeta Spa']);
        Customer::factory()->create(['company_name' => 'Alfa Srl']);
        Customer::factory()->person()->create(['first_name' => 'Mario', 'last_name' => 'Bianchi']);
        Invoice::factory()->count(2)->for($zeta)->create();

        $this->getJson(route('v1.customers.index'))
            ->assertOk()
            ->assertJsonPath('data.0.display_name', 'Alfa Srl')
            ->assertJsonPath('data.1.display_name', 'Mario Bianchi')
            ->assertJsonPath('data.2.display_name', 'Zeta Spa')
            ->assertJsonPath('data.2.invoices_count', 2);
    }

    public function test_index_searches_by_name_vat_number_and_tax_code(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Customer::factory()->create(['company_name' => 'Rossi Srl', 'vat_number' => '11111111111']);
        Customer::factory()->create(['company_name' => 'Verdi Spa', 'vat_number' => '22222222222']);

        $this->getJson(route('v1.customers.index', ['search' => 'ross']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.company_name', 'Rossi Srl');

        $this->getJson(route('v1.customers.index', ['search' => '2222']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.company_name', 'Verdi Spa');
    }

    public function test_store_creates_a_company_and_normalizes_codes(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson(route('v1.customers.store'), [...$this->companyPayload(), 'vat_number' => '012 345 678 90'])
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'Rossi Srl')
            ->assertJsonPath('data.vat_country', 'IT')
            ->assertJsonPath('data.vat_number', '01234567890')
            ->assertJsonPath('data.sdi_code', 'ABC1234')
            ->assertJsonPath('data.province', 'MI');
    }

    public function test_store_creates_a_private_person_with_tax_code_only(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson(route('v1.customers.store'), [
            ...$this->companyPayload(),
            'company_name' => null,
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
            'vat_number' => null,
            'tax_code' => 'rssmra80a01f205x',
            'sdi_code' => '0000000',
        ])
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'Mario Rossi')
            ->assertJsonPath('data.tax_code', 'RSSMRA80A01F205X');
    }

    public function test_store_requires_a_name_and_a_fiscal_identifier(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson(route('v1.customers.store'), [
            ...$this->companyPayload(),
            'company_name' => null,
            'vat_number' => null,
            'tax_code' => null,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_name', 'vat_number']);
    }

    public function test_store_rejects_both_company_name_and_person_name(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson(route('v1.customers.store'), [...$this->companyPayload(), 'first_name' => 'Mario', 'last_name' => 'Rossi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_name']);
    }

    public function test_store_validates_italian_formats(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson(route('v1.customers.store'), [
            ...$this->companyPayload(),
            'vat_number' => '12345',
            'tax_code' => 'ABC',
            'sdi_code' => '12',
            'postal_code' => '201',
            'province' => null,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['vat_number', 'tax_code', 'sdi_code', 'postal_code', 'province']);
    }

    public function test_foreign_customer_has_free_vat_number_and_no_province(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson(route('v1.customers.store'), [
            ...$this->companyPayload(),
            'vat_country' => 'de',
            'vat_number' => '123456789',
            'tax_code' => null,
            'country' => 'de',
            'province' => null,
            'postal_code' => '00000',
        ])
            ->assertCreated()
            ->assertJsonPath('data.vat_country', 'DE')
            ->assertJsonPath('data.country', 'DE');
    }

    public function test_vat_number_is_unique_per_country(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Customer::factory()->create(['vat_country' => 'IT', 'vat_number' => '01234567890']);

        $this->postJson(route('v1.customers.store'), $this->companyPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['vat_number']);
    }

    public function test_update_keeps_its_own_vat_number(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $customer = Customer::factory()->create(['vat_number' => '01234567890']);

        $this->putJson(route('v1.customers.update', $customer), [...$this->companyPayload(), 'company_name' => 'Rossi Spa'])
            ->assertOk()
            ->assertJsonPath('data.company_name', 'Rossi Spa');
    }

    public function test_customer_without_invoices_can_be_deleted(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $customer = Customer::factory()->create();

        $this->deleteJson(route('v1.customers.destroy', $customer))->assertNoContent();

        $this->assertModelMissing($customer);
    }

    public function test_customer_with_invoices_cannot_be_deleted(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $customer = Customer::factory()->create();
        Invoice::factory()->for($customer)->create();

        $this->deleteJson(route('v1.customers.destroy', $customer))
            ->assertForbidden()
            ->assertJsonPath('message', 'Il cliente ha delle fatture e non può essere eliminato.');

        $this->assertModelExists($customer);
    }
}
