<?php

namespace App\Models;

use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Testata della fattura elettronica (FatturaPA).
 *
 * `status` non è fillable di proposito: deve cambiare solo tramite una transizione
 * di stato, che scrive anche una riga in `invoice_statuses`.
 *
 * @property int $id
 * @property string $document_type
 * @property int|null $fiscal_year
 * @property string|null $number
 * @property Carbon|null $issue_date
 * @property Carbon|null $due_date
 * @property string $currency
 * @property string $taxable_amount
 * @property string $vat_amount
 * @property string $total_amount
 * @property string $status
 * @property string|null $sdi_identifier
 * @property string|null $sdi_filename
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, InvoiceDetail> $details
 * @property-read Collection<int, InvoiceStatus> $statusHistory
 */
#[Fillable([
    'document_type',
    'fiscal_year',
    'number',
    'issue_date',
    'due_date',
    'currency',
    'taxable_amount',
    'vat_amount',
    'total_amount',
    'sdi_identifier',
    'sdi_filename',
    'notes',
])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    /**
     * Default allineati a quelli della migration, così il model li ha già in memoria
     * senza dover ricaricare la riga dal database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'document_type' => 'TD01',
        'currency' => 'EUR',
        'status' => 'draft',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'issue_date' => 'date',
            'due_date' => 'date',
            'taxable_amount' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    /**
     * Righe della fattura, in ordine di documento.
     *
     * @return HasMany<InvoiceDetail, $this>
     */
    public function details(): HasMany
    {
        return $this->hasMany(InvoiceDetail::class)->orderBy('line_number');
    }

    /**
     * Storico dei cambi di stato, dal più vecchio.
     *
     * @return HasMany<InvoiceStatus, $this>
     */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(InvoiceStatus::class)->orderBy('created_at')->orderBy('id');
    }
}
