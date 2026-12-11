<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Durata di un token prima che scada.
     */
    private const TOKEN_LIFETIME_DAYS = 30;

    /**
     * Verifica le credenziali e restituisce un nuovo token Bearer.
     *
     * Il token in chiaro esiste solo in questa risposta: nel database finisce solo il suo hash.
     *
     * La password si verifica sempre, anche se l'email non esiste (contro un hash fittizio):
     * così il tempo di risposta non rivela quali email sono registrate.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();
        $passwordMatches = Hash::check($request->validated('password'), $user->password ?? $this->dummyPasswordHash());

        if (! $user || ! $passwordMatches) {
            throw ValidationException::withMessages([
                'email' => 'Credenziali non valide.',
            ]);
        }

        $expiresAt = now()->addDays(self::TOKEN_LIFETIME_DAYS);
        $token = $user->createToken($request->validated('device_name', 'api'), ['*'], $expiresAt);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Revoca il token usato per questa richiesta: gli altri dispositivi restano connessi.
     */
    /**
     * Hash di una password a caso, calcolato una volta per processo con lo stesso costo di quelli veri.
     */
    private function dummyPasswordHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(40));
    }

    public function logout(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    /**
     * L'utente proprietario del token.
     */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
