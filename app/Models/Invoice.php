<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\SdiStatus;
use App\Exceptions\InvalidStatusTransition;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Testata della fattura elettronica (FatturaPA).
 *
 * `status` e `sdi_status` non sono fillable di proposito: cambiano solo tramite
 * transitionTo() e transitionSdiTo(), che controllano la macchina a stati e scrivono
 * anche una riga di storico in `invoice_statuses`.
 *
 * @property int $id
 * @property int|null $customer_id
 * @property string $document_type
 * @property int|null $fiscal_year
 * @property string|null $number
 * @property Carbon|null $issue_date
 * @property Carbon|null $due_date
 * @property string $currency
 * @property string $taxable_amount
 * @property string $vat_amount
 * @property string $total_amount
 * @property InvoiceStatus $status
 * @property SdiStatus|null $sdi_status
 * @property string|null $sdi_identifier
 * @property string|null $sdi_filename
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Customer|null $customer
 * @property-read Collection<int, InvoiceDetail> $details
 * @property-read Collection<int, InvoiceStatusChange> $statusHistory
 */
#[Fillable([
    'customer_id',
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
            'status' => InvoiceStatus::class,
            'sdi_status' => SdiStatus::class,
        ];
    }

    /**
     * Cliente intestatario. Null solo per le fatture create prima dell'anagrafica clienti.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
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
     * @return HasMany<InvoiceStatusChange, $this>
     */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(InvoiceStatusChange::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * Crea una bozza con le sue righe e il primo record di storico, in un'unica transazione.
     * La usano sia l'API REST sia il server MCP.
     *
     * @param  array<string, mixed>  $attributes  campi della testata già validati
     * @param  list<array<string, mixed>>  $details  righe già validate
     */
    public static function createDraft(array $attributes, array $details, User $createdBy): self
    {
        return DB::transaction(function () use ($attributes, $details, $createdBy): self {
            $invoice = new self($attributes);
            $invoice->status = InvoiceStatus::Draft;
            $invoice->save();

            $invoice->replaceDetails($details);

            $invoice->statusHistory()->create([
                'from_status' => null,
                'to_status' => InvoiceStatus::Draft->value,
                'changed_by' => $createdBy->id,
            ]);

            return $invoice;
        });
    }

    /**
     * Sostituisce tutte le righe (numerate da 1) e ricalcola i totali.
     * Il totale di riga lo calcola sempre il server.
     *
     * @param  list<array{description: string, quantity: numeric-string|int|float, unit_of_measure?: string|null, unit_price: numeric-string|int|float, discount_percentage?: numeric-string|int|float|null, vat_rate: numeric-string|int|float, vat_nature?: string|null}>  $details
     */
    public function replaceDetails(array $details): void
    {
        $this->details()->delete();

        foreach (array_values($details) as $index => $detail) {
            $this->details()->create([
                ...$detail,
                'line_number' => $index + 1,
                'total_price' => InvoiceDetail::calculateTotalPrice(
                    $detail['quantity'],
                    $detail['unit_price'],
                    $detail['discount_percentage'] ?? null,
                ),
            ]);
        }

        $this->recalculateTotals();
    }

    /**
     * Emette la bozza: assegna anno, numero progressivo e data di emissione.
     *
     * Il lock sulle fatture dell'anno impedisce che due emissioni contemporanee
     * ricevano lo stesso numero. Chi può emettere lo decide InvoicePolicy::issue().
     */
    public function issue(User $issuedBy): void
    {
        DB::transaction(function () use ($issuedBy): void {
            $issueDate = today();

            $lastNumber = self::query()
                ->where('fiscal_year', $issueDate->year)
                ->lockForUpdate()
                ->max(DB::raw('number + 0'));

            $this->issue_date = $issueDate;
            $this->fiscal_year = $issueDate->year;
            $this->number = (string) ((int) $lastNumber + 1);
            $this->transitionTo(InvoiceStatus::Issued, $issuedBy);
        });
    }

    /**
     * Ricalcola imponibile, IVA e totale a partire dalle righe salvate.
     *
     * L'IVA si arrotonda per aliquota (come nel riepilogo FatturaPA), non per riga.
     */
    public function recalculateTotals(): void
    {
        /** @var array<string, float> $taxableByVatRate */
        $taxableByVatRate = [];

        foreach ($this->details()->get(['total_price', 'vat_rate']) as $detail) {
            $vatRate = (string) (float) $detail->vat_rate;
            $taxableByVatRate[$vatRate] = ($taxableByVatRate[$vatRate] ?? 0) + (float) $detail->total_price;
        }

        $vatAmount = 0.0;

        foreach ($taxableByVatRate as $vatRate => $taxable) {
            $vatAmount += round($taxable * (float) $vatRate / 100, 2);
        }

        $taxableAmount = round(array_sum($taxableByVatRate), 2);

        $this->update([
            'taxable_amount' => $taxableAmount,
            'vat_amount' => round($vatAmount, 2),
            'total_amount' => round($taxableAmount + $vatAmount, 2),
        ]);
    }

    /**
     * Cambia lo stato del ciclo di vita e lo registra nello storico, in un'unica transazione.
     *
     * @throws InvalidStatusTransition se la macchina a stati non consente il passaggio
     */
    public function transitionTo(InvoiceStatus $to, ?User $changedBy = null, ?string $reason = null): void
    {
        $from = $this->status;

        if (! $from->canTransitionTo($to)) {
            throw InvalidStatusTransition::between('stato', $from->value, $to->value);
        }

        DB::transaction(function () use ($from, $to, $changedBy, $reason): void {
            $this->status = $to;
            $this->save();

            $this->recordStatusChange('status', $from->value, $to->value, $changedBy, $reason);
        });
    }

    /**
     * Registra un esito della trasmissione SDI. Solo le fatture emesse si trasmettono.
     *
     * @throws InvalidStatusTransition se la fattura è in bozza o il passaggio non è consentito
     */
    public function transitionSdiTo(SdiStatus $to, ?User $changedBy = null, ?string $reason = null): void
    {
        $from = $this->sdi_status;

        if ($this->status === InvoiceStatus::Draft || ! SdiStatus::canTransition($from, $to)) {
            throw InvalidStatusTransition::between('stato SDI', $from?->value, $to->value);
        }

        DB::transaction(function () use ($from, $to, $changedBy, $reason): void {
            $this->sdi_status = $to;
            $this->save();

            $this->recordStatusChange('sdi_status', $from?->value, $to->value, $changedBy, $reason);
        });
    }

    /**
     * @param  'status'|'sdi_status'  $field
     */
    private function recordStatusChange(string $field, ?string $from, string $to, ?User $changedBy, ?string $reason): void
    {
        $this->statusHistory()->create([
            'field' => $field,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'changed_by' => $changedBy?->id,
        ]);
    }
}
