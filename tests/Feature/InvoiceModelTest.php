<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoiceDetail;
use App\Models\InvoiceStatusChange;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InvoiceModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_details_are_returned_in_line_order(): void
    {
        $invoice = Invoice::factory()
            ->has(InvoiceDetail::factory()->count(3)->state(new Sequence(
                ['line_number' => 3],
                ['line_number' => 1],
                ['line_number' => 2],
            )), 'details')
            ->create();

        $this->assertSame([1, 2, 3], $invoice->details->pluck('line_number')->all());
        $this->assertTrue($invoice->details->first()->invoice->is($invoice));
    }

    public function test_status_history_records_who_changed_the_status(): void
    {
        $user = User::factory()->create();
        $invoice = Invoice::factory()->create();

        $invoice->statusHistory()->create(['from_status' => null, 'to_status' => 'draft']);
        $invoice->statusHistory()->create([
            'from_status' => 'draft',
            'to_status' => 'approved',
            'changed_by' => $user->id,
        ]);

        $history = $invoice->statusHistory;

        $this->assertSame(['draft', 'approved'], $history->pluck('to_status')->all());
        $this->assertNull($history->first()->changedBy);
        $this->assertTrue($history->last()->changedBy->is($user));
        $this->assertInstanceOf(Carbon::class, $history->last()->created_at);
    }

    public function test_status_cannot_be_mass_assigned(): void
    {
        $invoice = Invoice::create(['status' => 'paid', 'notes' => 'test']);

        $this->assertSame(InvoiceStatus::Draft, $invoice->fresh()->status);
    }

    public function test_amounts_and_dates_are_cast(): void
    {
        $invoice = Invoice::factory()->issued()->create(['taxable_amount' => 100]);

        $this->assertSame('100.00', $invoice->taxable_amount);
        $this->assertInstanceOf(Carbon::class, $invoice->issue_date);
    }

    public function test_deleting_an_invoice_deletes_its_details_and_history(): void
    {
        $invoice = Invoice::factory()
            ->has(InvoiceDetail::factory()->count(2), 'details')
            ->has(InvoiceStatusChange::factory(), 'statusHistory')
            ->create();

        $invoice->delete();

        $this->assertDatabaseCount('invoice_details', 0);
        $this->assertDatabaseCount('invoice_statuses', 0);
    }
}
