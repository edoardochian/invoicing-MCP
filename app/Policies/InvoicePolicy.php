<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Chi può fare cosa sulle fatture.
 *
 * Per ora ogni utente autenticato vede e crea fatture (un'unica azienda, niente ruoli).
 * La regola di dominio è che solo le bozze si modificano o cancellano: una fattura
 * emessa è un documento fiscale e si corregge con una nota di credito.
 */
class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Invoice $invoice): Response
    {
        return $invoice->status === 'draft'
            ? Response::allow()
            : Response::deny('Solo le fatture in bozza possono essere modificate.');
    }

    public function delete(User $user, Invoice $invoice): Response
    {
        return $invoice->status === 'draft'
            ? Response::allow()
            : Response::deny('Solo le fatture in bozza possono essere eliminate. Per annullare una fattura emessa, emetti una nota di credito.');
    }

    public function issue(User $user, Invoice $invoice): Response
    {
        return $invoice->status === 'draft'
            ? Response::allow()
            : Response::deny('Solo le fatture in bozza possono essere emesse.');
    }
}
