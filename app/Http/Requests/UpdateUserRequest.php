<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Modifica di un account: il proprio, o quello di un collega con il permesso users.manage.
 * Si mandano solo i campi da cambiare.
 *
 * Per cambiare la password serve anche quella attuale di chi fa la richiesta: se qualcuno
 * ruba un token, non deve poter prendersi l'account cambiando la password.
 * Il ruolo lo cambia solo chi ha users.manage, e l'ultimo amministratore non può perderlo.
 */
class UpdateUserRequest extends FormRequest
{
    public function authorize(): Response
    {
        $response = Gate::inspect('update', $this->route('user'));

        if ($response->allowed() && $this->has('role')) {
            return Gate::inspect('changeRole', $this->route('user'));
        }

        return $response;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($this->route('user'))],
            'current_password' => ['required_with:password', 'current_password:sanctum'],
            'password' => ['sometimes', 'required', 'string', 'confirmed', Password::defaults()],
            'role' => ['sometimes', 'required', Rule::enum(Role::class)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->has('role') || $validator->errors()->has('role')) {
                    return;
                }

                /** @var User $user */
                $user = $this->route('user');

                if ($this->enum('role', Role::class) !== Role::Admin && $user->isLastAdmin()) {
                    $validator->errors()->add('role', 'È l\'unico amministratore: nomina prima un altro amministratore.');
                }
            },
        ];
    }
}
