<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Creazione di una fattura in bozza con le sue righe.
 *
 * Totali, numero di riga, numero fattura e stato non arrivano dal client:
 * li calcola o assegna il server.
 */
class StoreInvoiceRequest extends FormRequest
{
    /**
     * Tipi documento SDI gestiti.
     *
     * @var list<string>
     */
    public const DOCUMENT_TYPES = ['TD01', 'TD02', 'TD03', 'TD04', 'TD05', 'TD06', 'TD24', 'TD25'];

    /**
     * Nature IVA ammesse quando l'aliquota è 0 (FatturaPA 1.2.x).
     *
     * @var list<string>
     */
    public const VAT_NATURES = [
        'N1', 'N2.1', 'N2.2', 'N3.1', 'N3.2', 'N3.3', 'N3.4', 'N3.5', 'N3.6', 'N4', 'N5',
        'N6.1', 'N6.2', 'N6.3', 'N6.4', 'N6.5', 'N6.6', 'N6.7', 'N6.8', 'N6.9', 'N7',
    ];

    /**
     * Gate::inspect() interroga la InvoicePolicy e restituisce un Response:
     * se è un "deny", Laravel risponde 403 con il messaggio della policy.
     */
    public function authorize(): Response
    {
        return Gate::inspect('create', Invoice::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'document_type' => ['required', 'string', Rule::in(self::DOCUMENT_TYPES)],
            'due_date' => ['nullable', 'date'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:2000'],

            'details' => ['required', 'array', 'min:1', 'max:1000'],
            'details.*.description' => ['required', 'string', 'max:1000'],
            'details.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'details.*.unit_of_measure' => ['nullable', 'string', 'max:10'],
            'details.*.unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'details.*.discount_percentage' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
            'details.*.vat_rate' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'details.*.vat_nature' => ['nullable', 'string', Rule::in(self::VAT_NATURES)],
        ];
    }

    /**
     * Regola FatturaPA: con aliquota 0 la natura è obbligatoria, con aliquota > 0 è vietata.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('details', []) as $index => $detail) {
                    if ($validator->errors()->has("details.{$index}.vat_rate")) {
                        continue;
                    }

                    $hasZeroRate = (float) ($detail['vat_rate'] ?? 0) === 0.0;
                    $hasNature = filled($detail['vat_nature'] ?? null);

                    if ($hasZeroRate && ! $hasNature) {
                        $validator->errors()->add("details.{$index}.vat_nature", 'La natura IVA è obbligatoria quando l\'aliquota è 0.');
                    }

                    if (! $hasZeroRate && $hasNature) {
                        $validator->errors()->add("details.{$index}.vat_nature", 'La natura IVA va indicata solo con aliquota 0.');
                    }
                }
            },
        ];
    }
}
