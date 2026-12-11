<?php

namespace App\Http\Resources;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * L'utente autenticato visto dal frontend. Mai password o remember_token.
 *
 * `permissions` è la riga della griglia per il suo ruolo: il frontend la usa per
 * nascondere le azioni non consentite (il controllo vero resta nelle policy).
 *
 * @mixin User
 */
class UserResource extends JsonResource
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
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'permissions' => array_map(fn (Permission $permission): string => $permission->value, $this->role->permissions()),
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
        ];
    }
}
