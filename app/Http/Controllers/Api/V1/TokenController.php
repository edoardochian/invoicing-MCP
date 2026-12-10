<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TokenResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * I dispositivi collegati dell'utente: elenco e revoca.
 *
 * I token si creano solo con il login. Si cercano sempre dentro $request->user()->tokens(),
 * così il token di un altro utente risponde 404: non si scopre nemmeno che esiste.
 */
class TokenController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return TokenResource::collection($request->user()->tokens()->latest()->get());
    }

    public function destroy(Request $request, int $token): Response
    {
        $request->user()->tokens()->findOrFail($token)->delete();

        return response()->noContent();
    }
}
