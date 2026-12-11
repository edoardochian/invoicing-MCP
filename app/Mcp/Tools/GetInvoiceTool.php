<?php

namespace App\Mcp\Tools;

use App\Enums\Permission;
use App\Http\Resources\InvoiceResource;
use App\Mcp\Tools\Concerns\UsesAppRules;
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

#[Name('get-invoice')]
#[Description('Dettaglio completo di una fattura: cliente, righe, totali, storico degli stati e stati raggiungibili (allowed_statuses, allowed_sdi_statuses).')]
#[IsReadOnly]
class GetInvoiceTool extends Tool
{
    use UsesAppRules;

    protected function permission(): Permission
    {
        return Permission::ViewInvoices;
    }

    public function handle(Request $request): ResponseFactory
    {
        $invoice = $this->findInvoice($request);

        Gate::authorize('view', $invoice);

        return Response::structured(InvoiceResource::make($invoice->load(['customer', 'details', 'statusHistory.changedBy']))->resolve());
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice_id' => $schema->integer()->description('Id della fattura.')->required(),
        ];
    }
}
