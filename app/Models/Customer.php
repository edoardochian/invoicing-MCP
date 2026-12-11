<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Cliente a cui si intestano le fatture (CessionarioCommittente della FatturaPA).
 *
 * Un cliente è un'azienda (company_name) oppure una persona fisica (first_name + last_name).
 *
 * @property int $id
 * @property string|null $company_name
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string $vat_country
 * @property string|null $vat_number
 * @property string|null $tax_code
 * @property string|null $sdi_code
 * @property string|null $pec
 * @property string $address
 * @property string|null $street_number
 * @property string $postal_code
 * @property string $city
 * @property string|null $province
 * @property string $country
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read string $display_name
 * @property-read Collection<int, Invoice> $invoices
 */
#[Fillable([
    'company_name',
    'first_name',
    'last_name',
    'vat_country',
    'vat_number',
    'tax_code',
    'sdi_code',
    'pec',
    'address',
    'street_number',
    'postal_code',
    'city',
    'province',
    'country',
])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'vat_country' => 'IT',
        'country' => 'IT',
    ];

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Nome da mostrare: la ragione sociale o, per i privati, "Nome Cognome".
     *
     * @return Attribute<string, never>
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn (): string => $this->company_name ?? trim("{$this->first_name} {$this->last_name}"));
    }

    /**
     * Ricerca libera per nome, partita IVA o codice fiscale.
     *
     * @param  Builder<Customer>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $query->where(function (Builder $query) use ($term): void {
            $like = '%'.$term.'%';

            $query->where('company_name', 'like', $like)
                ->orWhere('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhere('vat_number', 'like', $like)
                ->orWhere('tax_code', 'like', $like);
        });
    }
}
