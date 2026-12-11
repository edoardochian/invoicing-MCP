<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\SdiStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InvoiceTransitionApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Ogni coppia (stato attuale, stato richiesto) per le fatture emesse.
     *
     * @return iterable<string, array{InvoiceStatus, InvoiceStatus}>
     */
    public static function statusPairs(): iterable
    {
        foreach (InvoiceStatus::cases() as $from) {
            if ($from === InvoiceStatus::Draft) {
                continue;
            }

            foreach (InvoiceStatus::cases() as $to) {
                yield "{$from->value} → {$to->value}" => [$from, $to];
            }
        }
    }

    /**
     * Ogni coppia (stato SDI attuale, stato SDI richiesto), compreso "non trasmessa".
     *
     * @return iterable<string, array{SdiStatus|null, SdiStatus}>
     */
    public static function sdiStatusPairs(): iterable
    {
        foreach ([null, ...SdiStatus::cases()] as $from) {
            foreach (SdiStatus::cases() as $to) {
                yield ($from?->value ?? 'none')." → {$to->value}" => [$from, $to];
            }
        }
    }

    #[DataProvider('statusPairs')]
    public function test_every_status_transition_follows_the_state_machine(InvoiceStatus $from, InvoiceStatus $to): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $invoice = Invoice::factory()->issued()->create(['status' => $from]);

        $response = $this->postJson(route('v1.invoices.status', $invoice), ['status' => $to->value, 'reason' => 'Test']);

        if ($from->canTransitionTo($to)) {
            $response->assertOk()->assertJsonPath('data.status', $to->value);
            $this->assertDatabaseHas('invoice_statuses', [
                'invoice_id' => $invoice->id,
                'field' => 'status',
                'from_status' => $from->value,
                'to_status' => $to->value,
                'reason' => 'Test',
                'changed_by' => $user->id,
            ]);
        } else {
            $response->assertUnprocessable()->assertJsonValidationErrors(['status']);
            $this->assertSame($from, $invoice->fresh()->status);
            $this->assertDatabaseCount('invoice_statuses', 0);
        }
    }

    #[DataProvider('sdiStatusPairs')]
    public function test_every_sdi_transition_follows_the_state_machine(?SdiStatus $from, SdiStatus $to): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $invoice = Invoice::factory()->issued()->create();
        $invoice->forceFill(['sdi_status' => $from])->save();

        $response = $this->postJson(route('v1.invoices.sdi-status', $invoice), ['sdi_status' => $to->value]);

        if (SdiStatus::canTransition($from, $to)) {
            $response->assertOk()
                ->assertJsonPath('data.sdi_status', $to->value)
                ->assertJsonPath('data.status', InvoiceStatus::Issued->value);
            $this->assertDatabaseHas('invoice_statuses', [
                'invoice_id' => $invoice->id,
                'field' => 'sdi_status',
                'from_status' => $from?->value,
                'to_status' => $to->value,
            ]);
        } else {
            $response->assertUnprocessable()->assertJsonValidationErrors(['sdi_status']);
            $this->assertSame($from, $invoice->fresh()->sdi_status);
        }
    }

    public function test_a_full_journey_on_both_axes(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $invoice = Invoice::factory()->create();

        $this->postJson(route('v1.invoices.issue', $invoice))->assertOk();

        foreach (['sent', 'rejected', 'sent', 'delivered'] as $sdiStatus) {
            $this->postJson(route('v1.invoices.sdi-status', $invoice), ['sdi_status' => $sdiStatus])->assertOk();
        }

        foreach (['partially_paid', 'overdue', 'paid'] as $status) {
            $this->postJson(route('v1.invoices.status', $invoice), ['status' => $status])->assertOk();
        }

        $response = $this->getJson(route('v1.invoices.show', $invoice))
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.sdi_status', 'delivered')
            ->assertJsonPath('data.allowed_statuses', [])
            ->assertJsonPath('data.allowed_sdi_statuses', ['accepted', 'refused', 'deadline_passed'])
            ->assertJsonCount(8, 'data.status_history');

        $this->assertSame(
            ['status', 'sdi_status', 'sdi_status', 'sdi_status', 'sdi_status', 'status', 'status', 'status'],
            array_column($response->json('data.status_history'), 'field'),
        );
    }

    public function test_drafts_cannot_change_status_on_either_axis(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $invoice = Invoice::factory()->create();

        $this->postJson(route('v1.invoices.status', $invoice), ['status' => 'paid'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Emetti la fattura prima di cambiarne lo stato.');

        $this->postJson(route('v1.invoices.sdi-status', $invoice), ['sdi_status' => 'sent'])->assertForbidden();

        $this->getJson(route('v1.invoices.show', $invoice))
            ->assertJsonPath('data.allowed_statuses', [])
            ->assertJsonPath('data.allowed_sdi_statuses', []);
    }

    public function test_unknown_statuses_are_rejected(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $invoice = Invoice::factory()->issued()->create();

        $this->postJson(route('v1.invoices.status', $invoice), ['status' => 'sent'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->postJson(route('v1.invoices.sdi-status', $invoice), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sdi_status']);
    }

    public function test_guests_cannot_change_status(): void
    {
        $invoice = Invoice::factory()->issued()->create();

        $this->postJson(route('v1.invoices.status', $invoice), ['status' => 'paid'])->assertUnauthorized();
        $this->postJson(route('v1.invoices.sdi-status', $invoice), ['sdi_status' => 'sent'])->assertUnauthorized();
    }

    public function test_the_model_refuses_invalid_transitions_even_outside_the_api(): void
    {
        $invoice = Invoice::factory()->issued()->create(['status' => InvoiceStatus::Paid]);

        $this->expectException(InvalidStatusTransition::class);

        $invoice->transitionTo(InvoiceStatus::Overdue);
    }

    public function test_the_model_refuses_to_transmit_a_draft(): void
    {
        $invoice = Invoice::factory()->create();

        $this->expectException(InvalidStatusTransition::class);

        $invoice->transitionSdiTo(SdiStatus::Sent);
    }
}
