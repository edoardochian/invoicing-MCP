<?php

namespace App\Policies\Concerns;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Primo controllo di ogni policy: il ruolo dell'utente consente l'azione?
 *
 * Restituisce il diniego oppure null, così la policy prosegue con le regole di dominio:
 * `return $this->denyWithout($user, Permission::ManageInvoices) ?? Response::allow();`
 */
trait ChecksPermissions
{
    protected function denyWithout(User $user, Permission $permission): ?Response
    {
        return $user->hasPermission($permission)
            ? null
            : Response::deny("Il tuo ruolo ({$user->role->label()}) non consente questa operazione.");
    }
}
