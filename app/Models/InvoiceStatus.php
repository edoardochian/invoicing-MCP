<?php

namespace App\Models;

use Database\Factories\InvoiceStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un cambio di stato della fattura. Append-only: le righe non si aggiornano mai.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string|null $reason
 * @property int|null $changed_by
 * @property Carbon $created_at
 * @property-read Invoice $invoice
 * @property-read User|null $changedBy
 */
#[Fillable([
    'from_status',
    'to_status',
    'reason',
    'changed_by',
])]
class InvoiceStatus extends Model
{
    /** @use HasFactory<InvoiceStatusFactory> */
    use HasFactory;

    /**
     * La tabella non ha la colonna `updated_at`.
     */
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Utente che ha fatto il cambio; null se automatico (SDI, job).
     *
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
