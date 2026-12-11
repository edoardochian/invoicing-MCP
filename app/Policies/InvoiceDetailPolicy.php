<?php

namespace App\Policies;

use App\Enums\InvoiceStatus;
use App\Enums\Permission;
use App\Models\Invoice;
use App\Models\InvoiceDetail;
use App\Models\User;
use App\Policies\Concerns\ChecksPermissions;
use Illuminate\Auth\Access\Response;

/**
 * Chi può fare cosa sulle righe di una fattura.
 *
 * Servono gli stessi permessi della testata (invoices.view / invoices.manage) e le righe
 * seguono la sua regola: si toccano solo finché la fattura è in bozza.
 * In più una fattura deve avere sempre almeno una riga.
 */
class InvoiceDetailPolicy
{
    use ChecksPermissions;

    public function viewAny(User $user, Invoice $invoice): Response
    {
        return $this->denyWithout($user, Permission::ViewInvoices) ?? Response::allow();
    }

    public function view(User $user, InvoiceDetail $detail): Response
    {
        return $this->denyWithout($user, Permission::ViewInvoices) ?? Response::allow();
    }

    public function create(User $user, Invoice $invoice): Response
    {
        return $this->denyWithout($user, Permission::ManageInvoices)
            ?? ($invoice->status === InvoiceStatus::Draft
                ? Response::allow()
                : Response::deny('Si possono aggiungere righe solo alle fatture in bozza.'));
    }

    public function update(User $user, InvoiceDetail $detail): Response
    {
        return $this->denyWithout($user, Permission::ManageInvoices)
            ?? ($detail->invoice->status === InvoiceStatus::Draft
                ? Response::allow()
                : Response::deny('Si possono modificare righe solo nelle fatture in bozza.'));
    }

    public function delete(User $user, InvoiceDetail $detail): Response
    {
        if ($denied = $this->denyWithout($user, Permission::ManageInvoices)) {
            return $denied;
        }

        if ($detail->invoice->status !== InvoiceStatus::Draft) {
            return Response::deny('Si possono eliminare righe solo nelle fatture in bozza.');
        }

        if ($detail->invoice->details()->count() <= 1) {
            return Response::deny('Una fattura deve avere almeno una riga.');
        }

        return Response::allow();
    }
}
