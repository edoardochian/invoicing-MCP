<?php

namespace App\Http\Resources;

use App\Models\InvoiceStatusChange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InvoiceStatusChange
 */
class InvoiceStatusChangeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * Dell'utente esponiamo solo id e nome: mai email o altri dati personali.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'field' => $this->field,
            'from_status' => $this->from_status,
            'to_status' => $this->to_status,
            'reason' => $this->reason,
            'changed_by' => $this->whenLoaded('changedBy', fn (): ?array => $this->changedBy ? [
                'id' => $this->changedBy->id,
                'name' => $this->changedBy->name,
            ] : null),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
