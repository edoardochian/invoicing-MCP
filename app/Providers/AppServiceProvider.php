<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    /**
     * Limiti per tenant: le chiavi iniziano con l'id del tenant, perché utenti di aziende
     * diverse possono avere lo stesso id.
     *
     * - login: 5 tentativi al minuto per email + IP (forza bruta su un account) e 20 al minuto
     *   per IP (chi prova una password su tante email diverse).
     * - api: 120 richieste al minuto per utente autenticato, 30 per IP se anonimo.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $tenantKey = (string) tenant('id');

            return [
                Limit::perMinute(5)->by($tenantKey.'|'.Str::lower((string) $request->input('email')).'|'.$request->ip()),
                Limit::perMinute(20)->by($tenantKey.'|ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('api', function (Request $request): Limit {
            $tenantKey = (string) tenant('id');

            return $request->user()
                ? Limit::perMinute(120)->by($tenantKey.'|user|'.$request->user()->id)
                : Limit::perMinute(30)->by($tenantKey.'|ip|'.$request->ip());
        });
    }
}
