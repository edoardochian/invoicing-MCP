<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * Un'azienda che usa il gestionale. Vive nel database centrale e ha un database tutto suo
 * (prefisso "tenant" + id, es. "tenantdemo") con utenti, clienti e fatture.
 *
 * Alla creazione stancl/tenancy crea il database e lancia le migration di
 * database/migrations/tenant (vedi TenancyServiceProvider::events()).
 *
 * @property string $id
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Domain> $domains
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase;
    use HasDomains;

    /**
     * Colonne vere della tabella tenants: tutto il resto finisce nella colonna JSON "data".
     *
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
        ];
    }
}
