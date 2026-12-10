<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

/**
 * Un cambio di stato che la macchina a stati non consente.
 *
 * Le API lo bloccano già in validazione; questa eccezione è la rete di sicurezza
 * per chiunque chiami il model direttamente (seeder, job, comandi artisan).
 */
class InvalidStatusTransition extends DomainException
{
    public static function between(string $field, ?string $from, string $to): self
    {
        return new self(sprintf('Passaggio di %s non consentito: da "%s" a "%s".', $field, $from ?? 'nessuno', $to));
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
