<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Modifica di un cliente: si manda l'anagrafica completa, con le stesse regole della creazione.
 */
class UpdateCustomerRequest extends StoreCustomerRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('customer'));
    }
}
