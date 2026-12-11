<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Customer;
use App\Models\User;
use App\Policies\Concerns\ChecksPermissions;
use Illuminate\Auth\Access\Response;

/**
 * Chi può fare cosa sui clienti.
 *
 * Prima il ruolo (customers.view / customers.manage, vedi Role), poi la regola di dominio:
 * un cliente che ha fatture non si elimina, altrimenti le fatture resterebbero senza intestatario.
 */
class CustomerPolicy
{
    use ChecksPermissions;

    public function viewAny(User $user): Response
    {
        return $this->denyWithout($user, Permission::ViewCustomers) ?? Response::allow();
    }

    public function view(User $user, Customer $customer): Response
    {
        return $this->denyWithout($user, Permission::ViewCustomers) ?? Response::allow();
    }

    public function create(User $user): Response
    {
        return $this->denyWithout($user, Permission::ManageCustomers) ?? Response::allow();
    }

    public function update(User $user, Customer $customer): Response
    {
        return $this->denyWithout($user, Permission::ManageCustomers) ?? Response::allow();
    }

    public function delete(User $user, Customer $customer): Response
    {
        return $this->denyWithout($user, Permission::ManageCustomers)
            ?? ($customer->invoices()->doesntExist()
                ? Response::allow()
                : Response::deny('Il cliente ha delle fatture e non può essere eliminato.'));
    }
}
