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
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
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
