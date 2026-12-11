<?php

declare(strict_types=1);

use App\Mcp\Servers\InvoicingServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
 * Rotte dei tenant: il dominio della richiesta (es. demo.localhost) identifica l'azienda
 * e da lì in poi ogni query va sul suo database. I middleware di tenancy hanno la priorità
 * più alta, quindi il tenant è già attivo quando partono autenticazione e route model binding.
 */

Route::middleware(['api', InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class])
    ->prefix('api')
    ->group(base_path('routes/api.php'));

/*
 * Server MCP per gli agenti AI: POST /mcp, autenticato con lo stesso token Bearer dell'API.
 * Ogni tool rispetta le policy e la griglia dei permessi del ruolo dell'utente.
 */
Route::middleware(['api', InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class, 'auth:sanctum', 'throttle:api'])
    ->group(function (): void {
        Mcp::web('/mcp', InvoicingServer::class)->name('mcp');
    });

/*
 * Single Page Application: ogni URL non-API restituisce la stessa pagina,
 * poi è Vue Router (nel browser) a decidere quale schermata mostrare.
 *
 * Una closure e non Route::view(): il ViewController di Route::view() viene istanziato
 * prima dei middleware e apre la sessione quando il tenant non è ancora attivo,
 * cioè sul database centrale.
 */
Route::middleware(['web', InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class])
    ->group(function (): void {
        Route::get('/{any?}', fn () => view('app'))
            ->where('any', '^(?!api|up|mcp).*$')
            ->name('spa');
    });
