<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvoiceStatus;
use App\Enums\SdiStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeInvoiceSdiStatusRequest;
use App\Http\Requests\ChangeInvoiceStatusRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;

/**
 * Cambi di stato di una fattura già emessa, uno per asse.
 *
 * Il controller è sottile: autorizzazione e validazione stanno nelle request,
 * la regola dei passaggi negli enum, la scrittura dello storico nel model.
 */
class InvoiceTransitionController extends Controller
{
    public function status(ChangeInvoiceStatusRequest $request, Invoice $invoice): InvoiceResource
    {
        $invoice->transitionTo(
            $request->enum('status', InvoiceStatus::class),
            $request->user(),
            $request->validated('reason'),
        );

        return new InvoiceResource($invoice->load(['details', 'statusHistory.changedBy']));
    }

    public function sdiStatus(ChangeInvoiceSdiStatusRequest $request, Invoice $invoice): InvoiceResource
    {
        $invoice->transitionSdiTo(
            $request->enum('sdi_status', SdiStatus::class),
            $request->user(),
            $request->validated('reason'),
        );

        return new InvoiceResource($invoice->load(['details', 'statusHistory.changedBy']));
    }
}
