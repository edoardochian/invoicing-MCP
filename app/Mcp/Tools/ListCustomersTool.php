<?php

namespace App\Mcp\Tools;

use App\Enums\Permission;
use App\Http\Resources\CustomerResource;
use App\Mcp\Tools\Concerns\UsesAppRules;
use App\Models\Customer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-customers')]
#[Description('Cerca i clienti per nome, ragione sociale, partita IVA o codice fiscale. Serve a trovare il customer_id per create-invoice-draft.')]
#[IsReadOnly]
class ListCustomersTool extends Tool
{
    use UsesAppRules;

    protected function permission(): Permission
    {
        return Permission::ViewCustomers;
    }

    public function handle(Request $request): ResponseFactory
    {
        Gate::authorize('viewAny', Customer::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $customers = Customer::query()
            ->when(trim($filters['search'] ?? '') !== '', fn ($query) => $query->search(trim($filters['search'])))
            ->withCount('invoices')
            ->orderByRaw('COALESCE(company_name, last_name)')
            ->orderBy('id')
            ->paginate(perPage: 20, page: $filters['page'] ?? 1);

        return Response::structured([
            'customers' => $customers->getCollection()->map(fn (Customer $customer): array => CustomerResource::make($customer)->resolve())->all(),
            'page' => $customers->currentPage(),
            'last_page' => $customers->lastPage(),
            'total' => $customers->total(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Testo da cercare. Vuoto: tutti i clienti in ordine alfabetico.'),
            'page' => $schema->integer()->description('Pagina, da 1 (20 clienti per pagina).'),
        ];
    }
}
