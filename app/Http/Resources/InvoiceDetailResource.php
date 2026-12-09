<?php

namespace App\Http\Resources;

use App\Models\InvoiceDetail;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InvoiceDetail
 */
class InvoiceDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'line_number' => $this->line_number,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_of_measure' => $this->unit_of_measure,
            'unit_price' => $this->unit_price,
            'discount_percentage' => $this->discount_percentage,
            'total_price' => $this->total_price,
            'vat_rate' => $this->vat_rate,
            'vat_nature' => $this->vat_nature,
        ];
    }
}
