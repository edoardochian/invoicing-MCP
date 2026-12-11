<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InvoiceApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function validPayload(): array
    {
        return [
            'customer_id' => Customer::factory()->create()->id,
            'document_type' => 'TD01',
            'due_date' => '2027-01-31',
            'details' => [
                ['description' => 'Consulenza', 'quantity' => 2, 'unit_price' => '100.00', 'vat_rate' => 22],
                ['description' => 'Licenza software', 'quantity' => 1, 'unit_price' => '200.00', 'discount_percentage' => 10, 'vat_rate' => 22],
                ['description' => 'Formazione esente', 'quantity' => 1, 'unit_price' => '50.00', 'vat_rate' => 0, 'vat_nature' => 'N4'],
            ],
        ];
    }

    public function test_guests_cannot_access_invoices(): void
    {
        $this->getJson(route('v1.invoices.index'))->assertUnauthorized();
    }

    public function test_index_lists_invoices_paginated_without_details(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Invoice::factory()->count(3)->has(InvoiceDetail::factory(), 'details')->create();

        $this->getJson(route('v1.invoices.index'))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonMissingPath('data.0.details')
            ->assertJsonPath('meta.total', 3);
    }

    public function test_index_filters_by_status(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Invoice::factory()->create();
        Invoice::factory()->issued()->create();

        $this->getJson(route('v1.invoices.index', ['status' => 'issued']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'issued');
    }

    public function test_index_includes_the_customer_and_filters_by_customer(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $customer = Customer::factory()->create(['company_name' => 'Rossi Srl']);
        Invoice::factory()->for($customer)->create();
        Invoice::factory()->create();

        $this->getJson(route('v1.invoices.index', ['customer_id' => $customer->id]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer.display_name', 'Rossi Srl');
    }

    public function test_show_returns_details_and_status_history(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $invoice = Invoice::factory()->has(InvoiceDetail::factory()->count(2), 'details')->create();
        $invoice->statusHistory()->create(['to_status' => 'draft', 'changed_by' => $user->id]);

        $this->getJson(route('v1.invoices.show', $invoice))
            ->assertOk()
            ->assertJsonCount(2, 'data.details')
            ->assertJsonPath('data.status_history.0.changed_by.name', $user->name)
            ->assertJsonMissingPath('data.status_history.0.changed_by.email');
    }

    public function test_store_creates_a_draft_with_server_calculated_totals(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson(route('v1.invoices.store'), [
            ...$this->validPayload(),
            'status' => 'paid',
            'taxable_amount' => '1.00',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.taxable_amount', '430.00')
            ->assertJsonPath('data.vat_amount', '83.60')
            ->assertJsonPath('data.total_amount', '513.60')
            ->assertJsonPath('data.details.1.line_number', 2)
            ->assertJsonPath('data.details.1.total_price', '180.00')
            ->assertJsonPath('data.status_history.0.to_status', 'draft')
            ->assertJsonPath('data.status_history.0.changed_by.id', $user->id)
            ->assertJsonPath('data.customer.id', $response->json('data.customer_id'));
    }

    public function test_store_requires_vat_nature_only_with_zero_rate(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $payload = $this->validPayload();
        $payload['details'][0]['vat_nature'] = 'N4';
        unset($payload['details'][2]['vat_nature']);

        $this->postJson(route('v1.invoices.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['details.0.vat_nature', 'details.2.vat_nature']);
    }

    public function test_store_requires_an_existing_customer(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson(route('v1.invoices.store'), [...$this->validPayload(), 'customer_id' => 999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id']);

        $payload = $this->validPayload();
        unset($payload['customer_id']);

        $this->postJson(route('v1.invoices.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id']);
    }

    public function test_store_requires_at_least_one_detail(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson(route('v1.invoices.store'), ['document_type' => 'TD01', 'details' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['details']);
    }

    public function test_update_replaces_details_of_a_draft(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->has(InvoiceDetail::factory()->count(5), 'details')->create();

        $this->putJson(route('v1.invoices.update', $invoice), $this->validPayload())
            ->assertOk()
            ->assertJsonCount(3, 'data.details')
            ->assertJsonPath('data.total_amount', '513.60');

        $this->assertDatabaseCount('invoice_details', 3);
    }

    public function test_issued_invoice_cannot_be_updated_or_deleted(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->issued()->create();

        $this->putJson(route('v1.invoices.update', $invoice), $this->validPayload())
            ->assertForbidden()
            ->assertJsonPath('message', 'Solo le fatture in bozza possono essere modificate.');

        $this->deleteJson(route('v1.invoices.destroy', $invoice))->assertForbidden();

        $this->assertModelExists($invoice);
    }

    public function test_draft_can_be_deleted(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->create();

        $this->deleteJson(route('v1.invoices.destroy', $invoice))->assertNoContent();

        $this->assertModelMissing($invoice);
    }

    public function test_draft_can_be_issued(): void
    {
        $this->travelTo('2026-03-15');
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $invoice = Invoice::factory()->create();

        $this->postJson(route('v1.invoices.issue', $invoice))
            ->assertOk()
            ->assertJsonPath('data.status', 'issued')
            ->assertJsonPath('data.number', '1')
            ->assertJsonPath('data.fiscal_year', 2026)
            ->assertJsonPath('data.issue_date', '2026-03-15');

        $this->assertDatabaseHas('invoice_statuses', [
            'invoice_id' => $invoice->id,
            'from_status' => 'draft',
            'to_status' => 'issued',
            'changed_by' => $user->id,
        ]);
    }

    public function test_issue_assigns_next_number_of_the_year(): void
    {
        $this->travelTo('2026-03-15');
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        Invoice::factory()->issued()->create([
            'fiscal_year' => 2026,
            'number' => '9',
        ]);
        $invoice = Invoice::factory()->create();

        $this->postJson(route('v1.invoices.issue', $invoice))
            ->assertOk()
            ->assertJsonPath('data.number', '10')
            ->assertJsonPath('data.fiscal_year', 2026);
    }

    public function test_issue_numbering_restarts_each_year(): void
    {
        $this->travelTo('2026-01-02');
        Sanctum::actingAs(User::factory()->create());
        Invoice::factory()->issued()->create([
            'fiscal_year' => 2025,
            'number' => '57',
        ]);
        $invoice = Invoice::factory()->create();

        $this->postJson(route('v1.invoices.issue', $invoice))
            ->assertOk()
            ->assertJsonPath('data.number', '1')
            ->assertJsonPath('data.fiscal_year', 2026);
    }

    public function test_draft_without_customer_cannot_be_issued(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->create(['customer_id' => null]);

        $this->postJson(route('v1.invoices.issue', $invoice))
            ->assertForbidden()
            ->assertJsonPath('message', 'Indica il cliente prima di emettere la fattura.');

        $this->assertSame(InvoiceStatus::Draft, $invoice->fresh()->status);
    }

    public function test_issued_invoice_cannot_be_issued_again(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->issued()->create();

        $this->postJson(route('v1.invoices.issue', $invoice))
            ->assertForbidden()
            ->assertJsonPath('message', 'Solo le fatture in bozza possono essere emesse.');

        $this->assertDatabaseMissing('invoice_statuses', [
            'invoice_id' => $invoice->id,
            'to_status' => 'issued',
        ]);
    }

    public function test_guests_cannot_issue_invoices(): void
    {
        $invoice = Invoice::factory()->create();

        $this->postJson(route('v1.invoices.issue', $invoice))->assertUnauthorized();

        $this->assertSame(InvoiceStatus::Draft, $invoice->fresh()->status);
    }
}
