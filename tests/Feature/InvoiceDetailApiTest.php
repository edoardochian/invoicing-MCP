<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoiceDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InvoiceDetailApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Bozza con due righe da 100,00 € al 22%: imponibile 200,00, IVA 44,00, totale 244,00.
     */
    private function draftWithTwoLines(): Invoice
    {
        $invoice = Invoice::factory()->create();

        foreach ([1, 2] as $lineNumber) {
            InvoiceDetail::factory()->for($invoice)->create([
                'line_number' => $lineNumber,
                'quantity' => 1,
                'unit_price' => '100.00',
                'total_price' => '100.00',
                'vat_rate' => 22,
            ]);
        }

        $invoice->recalculateTotals();

        return $invoice;
    }

    /**
     * @return array<string, mixed>
     */
    private function validLine(): array
    {
        return [
            'description' => 'Assistenza',
            'quantity' => 2,
            'unit_of_measure' => 'h',
            'unit_price' => '50.00',
            'discount_percentage' => 10,
            'vat_rate' => 22,
        ];
    }

    public function test_guests_cannot_access_details(): void
    {
        $invoice = $this->draftWithTwoLines();

        $this->getJson(route('v1.invoices.details.index', $invoice))->assertUnauthorized();
        $this->postJson(route('v1.invoices.details.store', $invoice), $this->validLine())->assertUnauthorized();
    }

    public function test_index_lists_details_in_line_order(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = $this->draftWithTwoLines();

        $this->getJson(route('v1.invoices.details.index', $invoice))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.line_number', 1)
            ->assertJsonPath('data.1.line_number', 2);
    }

    public function test_store_appends_a_line_and_recalculates_totals(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = $this->draftWithTwoLines();

        $this->postJson(route('v1.invoices.details.store', $invoice), [
            ...$this->validLine(),
            'line_number' => 99,
            'total_price' => '1.00',
        ])
            ->assertCreated()
            ->assertJsonPath('data.line_number', 3)
            ->assertJsonPath('data.total_price', '90.00');

        $invoice->refresh();
        $this->assertSame('290.00', $invoice->taxable_amount);
        $this->assertSame('63.80', $invoice->vat_amount);
        $this->assertSame('353.80', $invoice->total_amount);
    }

    public function test_store_validates_the_line(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = $this->draftWithTwoLines();

        $this->postJson(route('v1.invoices.details.store', $invoice), [
            ...$this->validLine(),
            'description' => '',
            'quantity' => 0,
            'vat_rate' => 0,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['description', 'quantity', 'vat_nature']);

        $this->assertDatabaseCount('invoice_details', 2);
    }

    public function test_store_is_forbidden_on_issued_invoices(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->issued()->create();

        $this->postJson(route('v1.invoices.details.store', $invoice), $this->validLine())
            ->assertForbidden()
            ->assertJsonPath('message', 'Si possono aggiungere righe solo alle fatture in bozza.');
    }

    public function test_show_returns_a_single_line(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = $this->draftWithTwoLines();
        $detail = $invoice->details->first();

        $this->getJson(route('v1.invoices.details.show', [$invoice, $detail]))
            ->assertOk()
            ->assertJsonPath('data.id', $detail->id);
    }

    public function test_a_line_of_another_invoice_is_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = $this->draftWithTwoLines();
        $otherDetail = $this->draftWithTwoLines()->details->first();

        $this->getJson(route('v1.invoices.details.show', [$invoice, $otherDetail]))->assertNotFound();
        $this->deleteJson(route('v1.invoices.details.destroy', [$invoice, $otherDetail]))->assertNotFound();

        $this->assertModelExists($otherDetail);
    }

    public function test_update_replaces_the_line_and_recalculates_totals(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = $this->draftWithTwoLines();
        $detail = $invoice->details->first();

        $this->putJson(route('v1.invoices.details.update', [$invoice, $detail]), [
            ...$this->validLine(),
            'vat_rate' => 0,
            'vat_nature' => 'N4',
        ])
            ->assertOk()
            ->assertJsonPath('data.line_number', 1)
            ->assertJsonPath('data.total_price', '90.00')
            ->assertJsonPath('data.vat_nature', 'N4');

        $invoice->refresh();
        $this->assertSame('190.00', $invoice->taxable_amount);
        $this->assertSame('22.00', $invoice->vat_amount);
        $this->assertSame('212.00', $invoice->total_amount);
    }

    public function test_update_is_forbidden_on_issued_invoices(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->issued()->create();
        $detail = InvoiceDetail::factory()->for($invoice)->create();

        $this->putJson(route('v1.invoices.details.update', [$invoice, $detail]), $this->validLine())
            ->assertForbidden();

        $this->assertNotSame('Assistenza', $detail->fresh()->description);
    }

    public function test_destroy_renumbers_following_lines_and_recalculates_totals(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = $this->draftWithTwoLines();
        InvoiceDetail::factory()->for($invoice)->create([
            'line_number' => 3,
            'quantity' => 1,
            'unit_price' => '50.00',
            'total_price' => '50.00',
            'vat_rate' => 22,
        ]);
        $firstLine = $invoice->details()->first();

        $this->deleteJson(route('v1.invoices.details.destroy', [$invoice, $firstLine]))->assertNoContent();

        $this->assertModelMissing($firstLine);
        $this->assertSame([1, 2], $invoice->details()->pluck('line_number')->all());

        $invoice->refresh();
        $this->assertSame('150.00', $invoice->taxable_amount);
        $this->assertSame('183.00', $invoice->total_amount);
    }

    public function test_the_last_line_cannot_be_deleted(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->create();
        $detail = InvoiceDetail::factory()->for($invoice)->create(['line_number' => 1]);

        $this->deleteJson(route('v1.invoices.details.destroy', [$invoice, $detail]))
            ->assertForbidden()
            ->assertJsonPath('message', 'Una fattura deve avere almeno una riga.');

        $this->assertModelExists($detail);
    }

    public function test_destroy_is_forbidden_on_issued_invoices(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $invoice = Invoice::factory()->issued()->create();
        $details = InvoiceDetail::factory()->for($invoice)->count(2)->sequence(['line_number' => 1], ['line_number' => 2])->create();

        $this->deleteJson(route('v1.invoices.details.destroy', [$invoice, $details->first()]))->assertForbidden();

        $this->assertModelExists($details->first());
    }
}
