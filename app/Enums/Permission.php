<?php

namespace App\Enums;

/**
 * Le azioni che un ruolo può consentire. Quale ruolo ha quali permessi lo decide Role::permissions().
 *
 * I valori viaggiano fino al frontend (UserResource) e decidono quali pulsanti mostrare:
 * se ne cambi uno, aggiorna anche resources/js.
 */
enum Permission: string
{
    case ViewCustomers = 'customers.view';
    case ManageCustomers = 'customers.manage';
    case ViewInvoices = 'invoices.view';
    case ManageInvoices = 'invoices.manage';
    case IssueInvoices = 'invoices.issue';
    case ChangeInvoiceStatus = 'invoices.change-status';
    case ChangeInvoiceSdiStatus = 'invoices.change-sdi-status';
    case ViewUsers = 'users.view';
    case ManageUsers = 'users.manage';

    public function label(): string
    {
        return match ($this) {
            self::ViewCustomers => 'Vedere i clienti',
            self::ManageCustomers => 'Creare, modificare ed eliminare clienti',
            self::ViewInvoices => 'Vedere le fatture',
            self::ManageInvoices => 'Creare, modificare ed eliminare fatture in bozza',
            self::IssueInvoices => 'Emettere fatture',
            self::ChangeInvoiceStatus => 'Cambiare lo stato delle fatture (pagata, scaduta…)',
            self::ChangeInvoiceSdiStatus => 'Registrare gli esiti dello SDI',
            self::ViewUsers => 'Vedere gli utenti',
            self::ManageUsers => 'Creare, modificare ed eliminare utenti e assegnare i ruoli',
        };
    }
}
