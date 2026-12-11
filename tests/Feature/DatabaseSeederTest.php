<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\TenantDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TenantDatabaseSeeder::class);
    }

    public function test_it_creates_the_demo_users(): void
    {
        $this->assertSame(5, User::count());
        $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
    }

    public function test_every_invoice_has_lines_and_coherent_totals(): void
    {
        $invoices = Invoice::with('details')->get();

        $this->assertCount(30, $invoices);

        foreach ($invoices as $invoice) {
            $this->assertNotNull($invoice->customer_id);
            $this->assertNotEmpty($invoice->details);
            $this->assertSame(range(1, $invoice->details->count()), $invoice->details->pluck('line_number')->all());
            $this->assertEqualsWithDelta(
                (float) $invoice->taxable_amount + (float) $invoice->vat_amount,
                (float) $invoice->total_amount,
                0.001,
            );
        }
    }

    public function test_each_status_axis_history_is_a_chain_ending_with_the_current_value(): void
    {
        foreach (Invoice::with('statusHistory')->get() as $invoice) {
            $statusChanges = $invoice->statusHistory->where('field', 'status')->values();
            $sdiChanges = $invoice->statusHistory->where('field', 'sdi_status')->values();

            $this->assertNull($statusChanges->first()->from_status);
            $this->assertSame(InvoiceStatus::Draft->value, $statusChanges->first()->to_status);
            $this->assertSame($invoice->status->value, $statusChanges->last()->to_status);
            $this->assertSame($invoice->sdi_status?->value, $sdiChanges->last()?->to_status);

            foreach ([$statusChanges, $sdiChanges] as $changes) {
                foreach ($changes->skip(1)->values() as $index => $change) {
                    $this->assertSame($changes[$index]->to_status, $change->from_status);
                }
            }
        }
    }

    public function test_drafts_are_never_transmitted_to_sdi(): void
    {
        $this->assertSame(0, Invoice::where('status', InvoiceStatus::Draft)->whereNotNull('sdi_status')->count());
        $this->assertGreaterThan(0, Invoice::whereNotNull('sdi_status')->count());
    }

    public function test_issued_invoices_are_numbered_from_one_each_year(): void
    {
        $numbersByYear = Invoice::query()
            ->whereNotNull('number')
            ->orderBy('issue_date')
            ->orderBy('id')
            ->get()
            ->groupBy('fiscal_year');

        $this->assertNotEmpty($numbersByYear);

        foreach ($numbersByYear as $invoices) {
            $this->assertSame(
                array_map('strval', range(1, $invoices->count())),
                $invoices->pluck('number')->all(),
            );
        }

        $this->assertSame(0, Invoice::where('status', InvoiceStatus::Draft)->whereNotNull('number')->count());
        $this->assertGreaterThan(3, Invoice::distinct()->count('status'));
    }
}
