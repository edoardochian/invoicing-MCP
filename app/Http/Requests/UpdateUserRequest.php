<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Modifica del proprio account. Si mandano solo i campi da cambiare.
 *
 * Per cambiare la password serve anche quella attuale: se qualcuno ruba un token,
 * non deve poter prendersi l'account cambiando la password.
 */
class UpdateUserRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('user'));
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
        ];
    }
}
