<?php

namespace App\Policies;

use App\Enums\InvoiceStatus;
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
        return $invoice->status === InvoiceStatus::Draft
            ? Response::allow()
            : Response::deny('Solo le fatture in bozza possono essere modificate.');
    }

    public function delete(User $user, Invoice $invoice): Response
    {
        return $invoice->status === InvoiceStatus::Draft
            ? Response::allow()
            : Response::deny('Solo le fatture in bozza possono essere eliminate. Per annullare una fattura emessa, emetti una nota di credito.');
    }

    /**
     * Si emette solo una bozza con un cliente: senza intestatario la FatturaPA non è valida.
     */
    public function issue(User $user, Invoice $invoice): Response
    {
        if ($invoice->status !== InvoiceStatus::Draft) {
            return Response::deny('Solo le fatture in bozza possono essere emesse.');
        }

        return $invoice->customer_id !== null
            ? Response::allow()
            : Response::deny('Indica il cliente prima di emettere la fattura.');
    }

    /**
     * Cambi di stato e di stato SDI: solo dopo l'emissione. Quali passaggi sono
     * ammessi lo decide la macchina a stati, controllata in validazione.
     */
    public function changeStatus(User $user, Invoice $invoice): Response
    {
        return $invoice->status !== InvoiceStatus::Draft
            ? Response::allow()
            : Response::deny('Emetti la fattura prima di cambiarne lo stato.');
    }
}
