<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Requests\UpdateInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends Controller
{
    /**
     * Elenco paginato, dalla più recente. Senza righe: la lista deve restare leggera.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Invoice::class);

        $invoices = Invoice::query()
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return InvoiceResource::collection($invoices);
    }

    /**
     * Crea la bozza, le sue righe e il primo record di storico in un'unica transazione.
     */
    public function store(StoreInvoiceRequest $request): InvoiceResource
    {
        $invoice = DB::transaction(function () use ($request): Invoice {
            $invoice = new Invoice($request->safe()->except('details'));
            $invoice->status = 'draft';
            $invoice->save();

            $this->replaceDetails($invoice, $request->validated('details'));

            $invoice->statusHistory()->create([
                'from_status' => null,
                'to_status' => 'draft',
                'changed_by' => $request->user()->id,
            ]);

            return $invoice;
        });

        return new InvoiceResource($invoice->load(['details', 'statusHistory.changedBy']));
    }

    /**
     * Dettaglio completo: righe e storico degli stati.
     */
    public function show(Invoice $invoice): InvoiceResource
    {
        Gate::authorize('view', $invoice);

        return new InvoiceResource($invoice->load(['details', 'statusHistory.changedBy']));
    }

    /**
     * Aggiorna una bozza: la testata e tutte le righe vengono sostituite.
     */
    public function update(UpdateInvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        DB::transaction(function () use ($request, $invoice): void {
            $invoice->update($request->safe()->except('details'));

            $this->replaceDetails($invoice, $request->validated('details'));
        });

        return new InvoiceResource($invoice->load(['details', 'statusHistory.changedBy']));
    }

    /**
     * Elimina una bozza (righe e storico spariscono con il cascade del database).
     */
    public function destroy(Invoice $invoice): Response
    {
        Gate::authorize('delete', $invoice);

        $invoice->delete();

        return response()->noContent();
    }

    /**
     * Sostituisce le righe della fattura e ricalcola i totali.
     *
     * Il totale di riga e l'IVA li calcola sempre il server: il client non è fidato.
     * L'IVA si arrotonda per aliquota (come nel riepilogo FatturaPA), non per riga.
     *
     * @param  list<array{description: string, quantity: numeric-string|int|float, unit_of_measure?: string|null, unit_price: numeric-string|int|float, discount_percentage?: numeric-string|int|float|null, vat_rate: numeric-string|int|float, vat_nature?: string|null}>  $details
     */
    private function replaceDetails(Invoice $invoice, array $details): void
    {
        $invoice->details()->delete();

        $taxableByVatRate = [];

        foreach (array_values($details) as $index => $detail) {
            $discountMultiplier = 1 - ((float) ($detail['discount_percentage'] ?? 0) / 100);
            $totalPrice = round((float) $detail['quantity'] * (float) $detail['unit_price'] * $discountMultiplier, 2);

            $invoice->details()->create([
                ...$detail,
                'line_number' => $index + 1,
                'total_price' => $totalPrice,
            ]);

            $vatRate = (string) (float) $detail['vat_rate'];
            $taxableByVatRate[$vatRate] = ($taxableByVatRate[$vatRate] ?? 0) + $totalPrice;
        }

        $vatAmount = 0.0;

        foreach ($taxableByVatRate as $vatRate => $taxable) {
            $vatAmount += round($taxable * (float) $vatRate / 100, 2);
        }

        $taxableAmount = round(array_sum($taxableByVatRate), 2);

        $invoice->update([
            'taxable_amount' => $taxableAmount,
            'vat_amount' => round($vatAmount, 2),
            'total_amount' => round($taxableAmount + $vatAmount, 2),
        ]);
    }

    /**
     * Emette una bozza: assegna anno, numero progressivo e data di emissione.
     *
     * Il lock sulle fatture dell'anno impedisce che due emissioni contemporanee
     * ricevano lo stesso numero.
     */
    public function issue(Request $request, Invoice $invoice): InvoiceResource
    {
        Gate::authorize('issue', $invoice);

        DB::transaction(function () use ($request, $invoice): void {
            $issueDate = today();

            $lastNumber = Invoice::query()
                ->where('fiscal_year', $issueDate->year)
                ->lockForUpdate()
                ->max(DB::raw('number + 0'));

            $invoice->issue_date = $issueDate;
            $invoice->fiscal_year = $issueDate->year;
            $invoice->number = (string) ((int) $lastNumber + 1);
            $invoice->status = 'issued';
            $invoice->save();

            $invoice->statusHistory()->create([
                'from_status' => 'draft',
                'to_status' => 'issued',
                'changed_by' => $request->user()->id,
            ]);
        });

        return new InvoiceResource($invoice->load(['details', 'statusHistory.changedBy']));
    }
}
