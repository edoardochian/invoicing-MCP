<?php

namespace App\Http\Requests;

use App\Enums\SdiStatus;
use App\Models\Invoice;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Registrazione manuale di un esito SDI.
 *
 * Quando collegheremo lo SDI vero, questi esiti arriveranno dalle sue notifiche
 * e non da un utente: per ora questo endpoint ci permette di simularli.
 */
class ChangeInvoiceSdiStatusRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('changeSdiStatus', $this->route('invoice'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'sdi_status' => ['required', Rule::enum(SdiStatus::class)],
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
                if ($validator->errors()->has('sdi_status')) {
                    return;
                }

                /** @var Invoice $invoice */
                $invoice = $this->route('invoice');
                $target = $this->enum('sdi_status', SdiStatus::class);

                if (! SdiStatus::canTransition($invoice->sdi_status, $target)) {
                    $validator->errors()->add('sdi_status', sprintf(
                        'Lo stato SDI non può passare da "%s" a "%s".',
                        $invoice->sdi_status?->label() ?? 'Non trasmessa',
                        $target->label(),
                    ));
                }
            },
        ];
    }
}
