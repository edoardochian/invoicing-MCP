<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Policies\Concerns\ChecksPermissions;
use Illuminate\Auth\Access\Response;

/**
 * Chi può fare cosa sugli utenti.
 *
 * Ognuno vede, modifica ed elimina il proprio account. Vedere i colleghi richiede
 * users.view; crearli, modificarli, eliminarli e assegnare i ruoli richiede users.manage.
 * L'ultimo amministratore non si può eliminare: l'azienda resterebbe senza nessuno
 * che gestisce gli utenti.
 */
class UserPolicy
{
    use ChecksPermissions;

    public function viewAny(User $user): Response
    {
        return $this->denyWithout($user, Permission::ViewUsers) ?? Response::allow();
    }

    public function view(User $user, User $model): Response
    {
        return $user->is($model)
            ? Response::allow()
            : ($this->denyWithout($user, Permission::ViewUsers) ?? Response::allow());
    }

    public function create(User $user): Response
    {
        return $this->denyWithout($user, Permission::ManageUsers) ?? Response::allow();
    }

    public function update(User $user, User $model): Response
    {
        return $user->is($model)
            ? Response::allow()
            : ($this->denyWithout($user, Permission::ManageUsers) ?? Response::allow());
    }

    /**
     * Assegnare un ruolo, anche a sé stessi: solo con users.manage,
     * altrimenti chiunque potrebbe promuoversi amministratore.
     */
    public function changeRole(User $user, User $model): Response
    {
        return $this->denyWithout($user, Permission::ManageUsers) ?? Response::allow();
    }

    public function delete(User $user, User $model): Response
    {
        if (! $user->is($model) && ($denied = $this->denyWithout($user, Permission::ManageUsers))) {
            return $denied;
        }

        return $model->isLastAdmin()
            ? Response::deny('È l\'unico amministratore: nomina prima un altro amministratore.')
            : Response::allow();
    }
}
