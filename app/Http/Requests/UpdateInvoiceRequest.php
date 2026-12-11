<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Modifica di una bozza: stesse regole della creazione (le righe vengono sostituite
 * per intero), cambia solo l'autorizzazione.
 */
class UpdateInvoiceRequest extends StoreInvoiceRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('invoice'));
    }
}
