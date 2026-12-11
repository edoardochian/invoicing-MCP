<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceStatusChangeResource;
use App\Models\Invoice;
use App\Models\InvoiceStatusChange;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Storico degli stati di una fattura: solo lettura.
 *
 * Niente create/update/delete di proposito: lo storico è un registro di audit.
 * Le righe nascono solo dalle transizioni di stato (creazione, emissione…),
 * e un registro che si può modificare non dimostra più niente.
 */
class InvoiceStatusController extends Controller
{
    public function index(Invoice $invoice): AnonymousResourceCollection
    {
        Gate::authorize('view', $invoice);

        return InvoiceStatusChangeResource::collection($invoice->statusHistory()->with('changedBy')->get());
    }

    public function show(Invoice $invoice, InvoiceStatusChange $status): InvoiceStatusChangeResource
    {
        Gate::authorize('view', $invoice);

        abort_unless($status->invoice_id === $invoice->id, 404);

        return new InvoiceStatusChangeResource($status->load('changedBy'));
    }
}
