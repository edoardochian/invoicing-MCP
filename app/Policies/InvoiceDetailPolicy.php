<?php

namespace App\Policies;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoiceDetail;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Chi può fare cosa sulle righe di una fattura.
 *
 * Le righe seguono la regola della testata: si toccano solo finché la fattura è in bozza.
 * In più una fattura deve avere sempre almeno una riga.
 */
class InvoiceDetailPolicy
{
    public function viewAny(User $user, Invoice $invoice): bool
    {
        return true;
    }

    public function view(User $user, InvoiceDetail $detail): bool
    {
        return true;
    }

    public function create(User $user, Invoice $invoice): Response
    {
        return $invoice->status === InvoiceStatus::Draft
            ? Response::allow()
            : Response::deny('Si possono aggiungere righe solo alle fatture in bozza.');
    }

    public function update(User $user, InvoiceDetail $detail): Response
    {
        return $detail->invoice->status === InvoiceStatus::Draft
            ? Response::allow()
            : Response::deny('Si possono modificare righe solo nelle fatture in bozza.');
    }

    public function delete(User $user, InvoiceDetail $detail): Response
    {
        if ($detail->invoice->status !== InvoiceStatus::Draft) {
            return Response::deny('Si possono eliminare righe solo nelle fatture in bozza.');
        }

        if ($detail->invoice->details()->count() <= 1) {
            return Response::deny('Una fattura deve avere almeno una riga.');
        }

        return Response::allow();
    }
}
