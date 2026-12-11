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
     * Elenco paginato, dalla più recente, filtrabile per stato e cliente.
     * Con il cliente ma senza righe: la lista deve restare leggera.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Invoice::class);

        $invoices = Invoice::query()
            ->with('customer')
            ->when($request->filled('customer_id'), fn ($query) => $query->where('customer_id', $request->integer('customer_id')))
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
        $invoice = Invoice::createDraft($request->safe()->except('details'), $request->validated('details'), $request->user());

        return new InvoiceResource($invoice->load(['customer', 'details', 'statusHistory.changedBy']));
    }

    /**
     * Dettaglio completo: righe e storico degli stati.
     */
    public function show(Invoice $invoice): InvoiceResource
    {
        Gate::authorize('view', $invoice);

        return new InvoiceResource($invoice->load(['customer', 'details', 'statusHistory.changedBy']));
    }

    /**
     * Aggiorna una bozza: la testata e tutte le righe vengono sostituite.
     */
    public function update(UpdateInvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        DB::transaction(function () use ($request, $invoice): void {
            $invoice->update($request->safe()->except('details'));

            $invoice->replaceDetails($request->validated('details'));
        });

        return new InvoiceResource($invoice->load(['customer', 'details', 'statusHistory.changedBy']));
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
     * Emette una bozza: anno, numero progressivo e data li assegna Invoice::issue().
     */
    public function issue(Request $request, Invoice $invoice): InvoiceResource
    {
        Gate::authorize('issue', $invoice);

        $invoice->issue($request->user());

        return new InvoiceResource($invoice->load(['customer', 'details', 'statusHistory.changedBy']));
    }
}
