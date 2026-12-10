<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Chi può fare cosa sugli utenti.
 *
 * Non esistono ancora i ruoli: ogni utente autenticato vede i colleghi e può invitarne
 * di nuovi, ma modifica ed elimina solo il proprio account. Quando arriveranno i ruoli
 * (es. "admin") le regole si allargano qui, in un solo punto.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, User $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, User $model): Response
    {
        return $user->is($model)
            ? Response::allow()
            : Response::deny('Puoi modificare solo il tuo account.');
    }

    public function delete(User $user, User $model): Response
    {
        return $user->is($model)
            ? Response::allow()
            : Response::deny('Puoi eliminare solo il tuo account.');
    }
}
