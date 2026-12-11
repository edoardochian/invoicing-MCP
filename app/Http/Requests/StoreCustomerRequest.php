<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Creazione di un cliente, con i vincoli del CessionarioCommittente FatturaPA.
 *
 * - Denominazione oppure Nome + Cognome, mai entrambi.
 * - Almeno uno tra partita IVA e codice fiscale.
 * - Per i clienti italiani: partita IVA di 11 cifre e provincia obbligatoria.
 */
class StoreCustomerRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('create', Customer::class);
    }

    /**
     * Codici e sigle in maiuscolo, partita IVA senza spazi: l'utente può scriverli
     * come vuole, nel database arrivano nel formato richiesto dallo SDI.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['vat_country', 'tax_code', 'sdi_code', 'province', 'country'] as $field) {
            if (is_string($this->input($field))) {
                $normalized[$field] = strtoupper(trim($this->input($field)));
            }
        }

        if (is_string($this->input('vat_number'))) {
            $normalized['vat_number'] = preg_replace('/\s+/', '', $this->input('vat_number'));
        }

        $this->merge($normalized);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $vatCountry = $this->input('vat_country', 'IT');
        $isItalian = $this->input('country', 'IT') === 'IT';

        return [
            'company_name' => ['nullable', 'string', 'max:80', 'required_without_all:first_name,last_name', 'prohibits:first_name,last_name'],
            'first_name' => ['nullable', 'string', 'max:60', 'required_with:last_name'],
            'last_name' => ['nullable', 'string', 'max:60', 'required_with:first_name'],

            'vat_country' => ['sometimes', 'string', 'size:2', 'alpha:ascii'],
            'vat_number' => [
                'nullable',
                'string',
                'required_without:tax_code',
                $vatCountry === 'IT' ? 'digits:11' : 'max:28',
                Rule::unique(Customer::class)->where('vat_country', $vatCountry)->ignore($this->route('customer')),
            ],
            'tax_code' => ['nullable', 'string', 'regex:/^([A-Z0-9]{16}|\d{11})$/'],

            'sdi_code' => ['nullable', 'string', 'regex:/^[A-Z0-9]{7}$/'],
            'pec' => ['nullable', 'string', 'email', 'max:255'],

            'address' => ['required', 'string', 'max:60'],
            'street_number' => ['nullable', 'string', 'max:8'],
            'postal_code' => ['required', 'string', 'digits:5'],
            'city' => ['required', 'string', 'max:60'],
            'province' => [$isItalian ? 'required' : 'nullable', 'string', 'size:2', 'alpha:ascii'],
            'country' => ['sometimes', 'string', 'size:2', 'alpha:ascii'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tax_code.regex' => 'Il codice fiscale deve avere 16 caratteri (persona) o 11 cifre (azienda).',
            'sdi_code.regex' => 'Il codice destinatario deve avere 7 caratteri alfanumerici.',
        ];
    }
}
