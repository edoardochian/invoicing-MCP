<?php

namespace App\Http\Requests;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Cambio dello stato del ciclo di vita (pagata, scaduta, contestata…).
 *
 * Due controlli separati: rules() verifica che lo stato esista,
 * after() che la macchina a stati consenta il passaggio da quello attuale.
 */
class ChangeInvoiceStatusRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('changeStatus', $this->route('invoice'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(InvoiceStatus::class)],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('status')) {
                    return;
                }

                /** @var Invoice $invoice */
                $invoice = $this->route('invoice');
                $target = $this->enum('status', InvoiceStatus::class);

                if (! $invoice->status->canTransitionTo($target)) {
                    $validator->errors()->add('status', sprintf(
                        'Una fattura "%s" non può passare a "%s".',
                        $invoice->status->label(),
                        $target->label(),
                    ));
                }
            },
        ];
    }
}
