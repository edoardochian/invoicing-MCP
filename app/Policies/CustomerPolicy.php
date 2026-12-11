<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Chi può fare cosa sui clienti.
 *
 * Come per le fatture, ogni utente autenticato gestisce l'anagrafica. L'unico vincolo
 * di dominio: un cliente che ha fatture non si elimina, altrimenti le fatture
 * resterebbero senza intestatario.
 */
class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Customer $customer): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Customer $customer): bool
    {
        return true;
    }

    public function delete(User $user, Customer $customer): Response
    {
        return $customer->invoices()->doesntExist()
            ? Response::allow()
            : Response::deny('Il cliente ha delle fatture e non può essere eliminato.');
    }
}
