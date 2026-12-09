<?php

namespace App\Models;

use Database\Factories\InvoiceDetailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riga della fattura (DettaglioLinee).
 *
 * @property int $id
 * @property int $invoice_id
 * @property int $line_number
 * @property string $description
 * @property string $quantity
 * @property string|null $unit_of_measure
 * @property string $unit_price
 * @property string|null $discount_percentage
 * @property string $total_price
 * @property string $vat_rate
 * @property string|null $vat_nature
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Invoice $invoice
 */
#[Fillable([
    'line_number',
    'description',
    'quantity',
    'unit_of_measure',
    'unit_price',
    'discount_percentage',
    'total_price',
    'vat_rate',
    'vat_nature',
])]
class InvoiceDetail extends Model
{
    /** @use HasFactory<InvoiceDetailFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'line_number' => 'integer',
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'discount_percentage' => 'decimal:2',
            'total_price' => 'decimal:2',
            'vat_rate' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
