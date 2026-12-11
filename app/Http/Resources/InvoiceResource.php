<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Enums\SdiStatus;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contratto JSON della fattura verso il frontend.
 *
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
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
            'customer_id' => $this->customer_id,
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'document_type' => $this->document_type,
            'fiscal_year' => $this->fiscal_year,
            'number' => $this->number,
            'issue_date' => $this->issue_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'currency' => $this->currency,
            'taxable_amount' => $this->taxable_amount,
            'vat_amount' => $this->vat_amount,
            'total_amount' => $this->total_amount,
            'status' => $this->status->value,
            'sdi_status' => $this->sdi_status?->value,
            'allowed_statuses' => $this->allowedStatuses(),
            'allowed_sdi_statuses' => $this->allowedSdiStatuses(),
            'sdi_identifier' => $this->sdi_identifier,
            'notes' => $this->notes,
            'details' => InvoiceDetailResource::collection($this->whenLoaded('details')),
            'status_history' => InvoiceStatusChangeResource::collection($this->whenLoaded('statusHistory')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Prossimi stati possibili, così il frontend non deve conoscere la macchina a stati.
     * Per le bozze è vuoto: si passa a "emessa" solo con l'emissione.
     *
     * @return list<string>
     */
    private function allowedStatuses(): array
    {
        if ($this->status === InvoiceStatus::Draft) {
            return [];
        }

        return array_map(fn (InvoiceStatus $status): string => $status->value, $this->status->allowedTransitions());
    }

    /**
     * @return list<string>
     */
    private function allowedSdiStatuses(): array
    {
        if ($this->status === InvoiceStatus::Draft) {
            return [];
        }

        return array_map(fn (SdiStatus $status): string => $status->value, SdiStatus::allowedTransitionsFrom($this->sdi_status));
    }
}
