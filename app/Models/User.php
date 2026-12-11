<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Permission;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Utente di un'azienda. Vive nel database del tenant.
 *
 * `role` non è fillable di proposito: lo assegna solo chi ha il permesso users.manage,
 * esplicitamente nel controller.
 *
 * @property Role $role
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Default allineato alla migration.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'operator',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
        ];
    }

    public function hasPermission(Permission $permission): bool
    {
        return $this->role->allows($permission);
    }

    /**
     * Vero se è l'unico amministratore rimasto: non può perdere il ruolo né essere eliminato,
     * altrimenti nessuno potrebbe più gestire gli utenti dell'azienda.
     */
    public function isLastAdmin(): bool
    {
        return $this->role === Role::Admin
            && static::query()->where('role', Role::Admin)->whereKeyNot($this->id)->doesntExist();
    }
}
