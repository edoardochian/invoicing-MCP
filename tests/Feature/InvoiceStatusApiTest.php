<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InvoiceStatusApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_read_the_status_history(): void
    {
        $invoice = Invoice::factory()->create();

        $this->getJson(route('v1.invoices.statuses.index', $invoice))->assertUnauthorized();
    }

    public function test_index_lists_the_history_from_the_oldest(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $invoice = Invoice::factory()->create();
        $invoice->statusHistory()->create(['to_status' => 'draft', 'changed_by' => $user->id]);
        $invoice->statusHistory()->create(['from_status' => 'draft', 'to_status' => 'issued', 'changed_by' => $user->id]);

        $this->getJson(route('v1.invoices.statuses.index', $invoice))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.to_status', 'draft')
            ->assertJsonPath('data.1.to_status', 'issued')
            ->assertJsonPath('data.1.changed_by.name', $user->name)
            ->assertJsonMissingPath('data.1.changed_by.email');
    }

    public function test_show_returns_a_single_status_change(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->create();
        $status = $invoice->statusHistory()->create(['to_status' => 'draft', 'reason' => 'Creata a mano']);

        $this->getJson(route('v1.invoices.statuses.show', [$invoice, $status]))
            ->assertOk()
            ->assertJsonPath('data.reason', 'Creata a mano')
            ->assertJsonPath('data.changed_by', null);
    }

    public function test_a_status_change_of_another_invoice_is_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->create();
        $otherStatus = Invoice::factory()->create()->statusHistory()->create(['to_status' => 'draft']);

        $this->getJson(route('v1.invoices.statuses.show', [$invoice, $otherStatus]))->assertNotFound();
    }

    public function test_the_history_cannot_be_written_through_the_api(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->create();
        $status = $invoice->statusHistory()->create(['to_status' => 'draft']);
        $url = route('v1.invoices.statuses.show', [$invoice, $status]);

        $this->postJson(route('v1.invoices.statuses.index', $invoice), ['to_status' => 'paid'])->assertMethodNotAllowed();
        $this->putJson($url, ['to_status' => 'paid'])->assertMethodNotAllowed();
        $this->deleteJson($url)->assertMethodNotAllowed();

        $this->assertDatabaseCount('invoice_statuses', 1);
    }
}
