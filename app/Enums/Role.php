<?php

namespace App\Enums;

/**
 * Ruolo di un utente dentro la sua azienda (tenant).
 *
 * La griglia dei permessi è fissa nel codice, in permissions(): cambiarla richiede un deploy,
 * ma è sempre chiaro (e testato) chi può fare cosa.
 *
 * | Permesso                    | Admin | Operatore | Lettura |
 * |-----------------------------|:-----:|:---------:|:-------:|
 * | customers.view              |   ✓   |     ✓     |    ✓    |
 * | customers.manage            |   ✓   |     ✓     |         |
 * | invoices.view               |   ✓   |     ✓     |    ✓    |
 * | invoices.manage             |   ✓   |     ✓     |         |
 * | invoices.issue              |   ✓   |     ✓     |         |
 * | invoices.change-status      |   ✓   |     ✓     |         |
 * | invoices.change-sdi-status  |   ✓   |           |         |
 * | users.view                  |   ✓   |           |         |
 * | users.manage                |   ✓   |           |         |
 *
 * Il proprio account (vedere, modificare, eliminare) resta accessibile a tutti i ruoli.
 */
enum Role: string
{
    case Admin = 'admin';
    case Operator = 'operator';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Amministratore',
            self::Operator => 'Operatore',
            self::Viewer => 'Sola lettura',
        };
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Operator => [
                Permission::ViewCustomers,
                Permission::ManageCustomers,
                Permission::ViewInvoices,
                Permission::ManageInvoices,
                Permission::IssueInvoices,
                Permission::ChangeInvoiceStatus,
            ],
            self::Viewer => [
                Permission::ViewCustomers,
                Permission::ViewInvoices,
            ],
        };
    }

    public function allows(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }
}
