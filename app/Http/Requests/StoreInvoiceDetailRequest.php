<?php

namespace App\Http\Requests;

use App\Models\InvoiceDetail;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Aggiunta di una singola riga a una fattura in bozza.
 *
 * Le regole di una riga vivono qui e le riusa anche StoreInvoiceRequest,
 * così una riga è valida allo stesso modo in entrambe le API.
 */
class StoreInvoiceDetailRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('create', [InvoiceDetail::class, $this->route('invoice')]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return self::lineRules();
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('vat_rate')) {
                    return;
                }

                $error = self::vatNatureError($this->input('vat_rate'), $this->input('vat_nature'));

                if ($error !== null) {
                    $validator->errors()->add('vat_nature', $error);
                }
            },
        ];
    }

    /**
     * Regole di una riga. Con un prefisso (es. "details.*.") si applicano a un array di righe.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function lineRules(string $prefix = ''): array
    {
        return [
            "{$prefix}description" => ['required', 'string', 'max:1000'],
            "{$prefix}quantity" => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            "{$prefix}unit_of_measure" => ['nullable', 'string', 'max:10'],
            "{$prefix}unit_price" => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            "{$prefix}discount_percentage" => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
            "{$prefix}vat_rate" => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            "{$prefix}vat_nature" => ['nullable', 'string', Rule::in(StoreInvoiceRequest::VAT_NATURES)],
        ];
    }

    /**
     * Regola FatturaPA: con aliquota 0 la natura è obbligatoria, con aliquota > 0 è vietata.
     */
    public static function vatNatureError(mixed $vatRate, mixed $vatNature): ?string
    {
        $hasZeroRate = (float) ($vatRate ?? 0) === 0.0;
        $hasNature = filled($vatNature);

        if ($hasZeroRate && ! $hasNature) {
            return 'La natura IVA è obbligatoria quando l\'aliquota è 0.';
        }

        if (! $hasZeroRate && $hasNature) {
            return 'La natura IVA va indicata solo con aliquota 0.';
        }

        return null;
    }
}
