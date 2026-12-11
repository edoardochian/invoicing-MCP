<?php

namespace App\Policies;

use App\Enums\InvoiceStatus;
use App\Enums\Permission;
use App\Models\Invoice;
use App\Models\User;
use App\Policies\Concerns\ChecksPermissions;
use Illuminate\Auth\Access\Response;

/**
 * Chi può fare cosa sulle fatture.
 *
 * Prima il ruolo (vedi la griglia in Role), poi le regole di dominio: solo le bozze
 * si modificano o cancellano, perché una fattura emessa è un documento fiscale
 * e si corregge con una nota di credito.
 */
class InvoicePolicy
{
    use ChecksPermissions;

    public function viewAny(User $user): Response
    {
        return $this->denyWithout($user, Permission::ViewInvoices) ?? Response::allow();
    }

    public function view(User $user, Invoice $invoice): Response
    {
        return $this->denyWithout($user, Permission::ViewInvoices) ?? Response::allow();
    }

    public function create(User $user): Response
    {
        return $this->denyWithout($user, Permission::ManageInvoices) ?? Response::allow();
    }

    public function update(User $user, Invoice $invoice): Response
    {
        return $this->denyWithout($user, Permission::ManageInvoices)
            ?? ($invoice->status === InvoiceStatus::Draft
                ? Response::allow()
                : Response::deny('Solo le fatture in bozza possono essere modificate.'));
    }

    public function delete(User $user, Invoice $invoice): Response
    {
        return $this->denyWithout($user, Permission::ManageInvoices)
            ?? ($invoice->status === InvoiceStatus::Draft
                ? Response::allow()
                : Response::deny('Solo le fatture in bozza possono essere eliminate. Per annullare una fattura emessa, emetti una nota di credito.'));
    }

    /**
     * Si emette solo una bozza con un cliente: senza intestatario la FatturaPA non è valida.
     */
    public function issue(User $user, Invoice $invoice): Response
    {
        if ($denied = $this->denyWithout($user, Permission::IssueInvoices)) {
            return $denied;
        }

        if ($invoice->status !== InvoiceStatus::Draft) {
            return Response::deny('Solo le fatture in bozza possono essere emesse.');
        }

        return $invoice->customer_id !== null
            ? Response::allow()
            : Response::deny('Indica il cliente prima di emettere la fattura.');
    }

    /**
     * Cambio dello stato del ciclo di vita: solo dopo l'emissione. Quali passaggi sono
     * ammessi lo decide la macchina a stati, controllata in validazione.
     */
    public function changeStatus(User $user, Invoice $invoice): Response
    {
        return $this->denyWithout($user, Permission::ChangeInvoiceStatus) ?? $this->denyIfDraft($invoice);
    }

    /**
     * Esiti dello SDI: permesso a parte, perché in produzione li registrerà
     * l'integrazione con lo SDI e non una persona.
     */
    public function changeSdiStatus(User $user, Invoice $invoice): Response
    {
        return $this->denyWithout($user, Permission::ChangeInvoiceSdiStatus) ?? $this->denyIfDraft($invoice);
    }

    private function denyIfDraft(Invoice $invoice): Response
    {
        return $invoice->status !== InvoiceStatus::Draft
            ? Response::allow()
            : Response::deny('Emetti la fattura prima di cambiarne lo stato.');
    }
}
