<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header di sicurezza su ogni risposta. X-Frame-Options e X-Content-Type-Options li mette già nginx.
 *
 * La Content-Security-Policy accetta solo script del nostro dominio con il nonce della richiesta:
 * se un attaccante riuscisse a iniettare un <script> nella pagina, il browser non lo eseguirebbe
 * e non potrebbe leggere il token da localStorage. Il nonce lo aggiungono da soli i tag di @vite;
 * gli script inline (es. il tema in app.blade.php) devono usare `nonce="{{ Vite::cspNonce() }}"`.
 *
 * La policy è la stessa in sviluppo e in produzione (anche il logger di Laravel Boost usa il nonce):
 * si aggiunge solo l'indirizzo del server di sviluppo di Vite quando `npm run dev` è attivo.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy($nonce));
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        $scriptSources = "'self' 'nonce-{$nonce}'";
        $connectSources = "'self'";

        if (Vite::isRunningHot()) {
            $viteServer = rtrim((string) file_get_contents(Vite::hotFile()));
            $scriptSources .= " {$viteServer}";
            $connectSources .= " {$viteServer} ".preg_replace('#^http#', 'ws', $viteServer);
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src {$scriptSources}",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src {$connectSources}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
    }
}
