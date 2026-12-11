<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    /**
     * Elenco paginato in ordine alfabetico.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        $users = User::query()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return UserResource::collection($users);
    }

    /**
     * La password arriva in chiaro e viene salvata come hash dal cast "hashed" del model.
     * Il ruolo non è fillable: si assegna qui, dopo che la request ha autorizzato e validato.
     */
    public function store(StoreUserRequest $request): UserResource
    {
        $user = new User($request->safe()->only(['name', 'email', 'password']));
        $user->role = $request->enum('role', Role::class) ?? Role::Operator;
        $user->save();

        return new UserResource($user);
    }

    public function show(User $user): UserResource
    {
        Gate::authorize('view', $user);

        return new UserResource($user);
    }

    /**
     * Se cambia l'email, va verificata di nuovo.
     */
    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $user->fill($request->safe()->only(['name', 'email', 'password']));

        if ($request->has('role')) {
            $user->role = $request->enum('role', Role::class);
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return new UserResource($user);
    }

    /**
     * Elimina l'account e i suoi token. Lo storico delle fatture resta:
     * la colonna changed_by diventa NULL grazie al nullOnDelete della foreign key.
     */
    public function destroy(User $user): Response
    {
        Gate::authorize('delete', $user);

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->delete();
        });

        return response()->noContent();
    }
}
