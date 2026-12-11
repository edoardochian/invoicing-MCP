<?php

namespace App\Mcp\Tools\Concerns;

use App\Enums\Permission;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\Route;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;

/**
 * Fa passare i tool MCP dalle stesse regole dell'API REST: niente logica duplicata.
 *
 * - shouldRegister(): l'agente vede solo i tool che il ruolo del suo utente consente
 *   (la griglia è in App\Enums\Role). Il controllo vero lo rifanno comunque le policy.
 * - validateWith(): esegue la Form Request dell'API (autorizzazione, normalizzazione,
 *   regole e controlli "after") sugli argomenti del tool. Un errore di validazione o di
 *   autorizzazione diventa un errore del tool con lo stesso messaggio dell'API.
 */
trait UsesAppRules
{
    /**
     * Il permesso che serve per usare il tool.
     */
    abstract protected function permission(): Permission;

    public function shouldRegister(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User && $user->hasPermission($this->permission());
    }

    /**
     * La fattura indicata dall'argomento invoice_id, o un errore di validazione leggibile dall'agente.
     */
    protected function findInvoice(Request $request): Invoice
    {
        $validated = $request->validate(
            ['invoice_id' => ['required', 'integer', Rule::exists(Invoice::class, 'id')]],
            ['invoice_id.exists' => 'Fattura non trovata.'],
        );

        return Invoice::findOrFail($validated['invoice_id']);
    }

    /**
     * @template TRequest of FormRequest
     *
     * @param  class-string<TRequest>  $formRequestClass
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $routeParameters  i parametri che la Form Request legge con $this->route(), es. ['invoice' => $invoice]
     * @return TRequest
     */
    protected function validateWith(string $formRequestClass, array $input, array $routeParameters = []): FormRequest
    {
        $formRequest = $formRequestClass::create('/mcp', 'POST', $input);
        $formRequest->setContainer(app())->setRedirector(app(Redirector::class));
        $formRequest->setUserResolver(fn (): ?User => auth()->user());

        $route = (new Route('POST', 'mcp', fn () => null))->bind($formRequest);

        foreach ($routeParameters as $name => $value) {
            $route->setParameter($name, $value);
        }

        $formRequest->setRouteResolver(fn (): Route => $route);
        $formRequest->validateResolved();

        return $formRequest;
    }
}
