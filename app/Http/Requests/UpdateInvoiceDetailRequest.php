<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Modifica di una riga: stesse regole dell'aggiunta (la riga viene sostituita per intero).
 */
class UpdateInvoiceDetailRequest extends StoreInvoiceDetailRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('detail'));
    }
}
