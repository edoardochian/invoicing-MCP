<?php

namespace App\Mcp\Tools;

use App\Enums\InvoiceStatus;
use App\Enums\Permission;
use App\Http\Resources\InvoiceResource;
use App\Mcp\Tools\Concerns\UsesAppRules;
use App\Models\Invoice;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-invoices')]
#[Description('Elenca le fatture dell\'azienda, dalla più recente. Filtri facoltativi per stato e cliente. Non include le righe: per quelle usa get-invoice.')]
#[IsReadOnly]
class ListInvoicesTool extends Tool
{
    use UsesAppRules;

    protected function permission(): Permission
    {
        return Permission::ViewInvoices;
    }

    public function handle(Request $request): ResponseFactory
    {
        Gate::authorize('viewAny', Invoice::class);

        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(InvoiceStatus::class)],
            'customer_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $invoices = Invoice::query()
            ->with('customer')
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['customer_id'] ?? null, fn ($query, int $customerId) => $query->where('customer_id', $customerId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $filters['per_page'] ?? 20, page: $filters['page'] ?? 1);

        return Response::structured([
            'invoices' => $invoices->getCollection()->map(fn (Invoice $invoice): array => InvoiceResource::make($invoice)->resolve())->all(),
            'page' => $invoices->currentPage(),
            'last_page' => $invoices->lastPage(),
            'total' => $invoices->total(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_column(InvoiceStatus::cases(), 'value'))->description('Solo le fatture in questo stato.'),
            'customer_id' => $schema->integer()->description('Solo le fatture di questo cliente.'),
            'page' => $schema->integer()->description('Pagina, da 1.'),
            'per_page' => $schema->integer()->description('Fatture per pagina, massimo 100 (default 20).'),
        ];
    }
}
