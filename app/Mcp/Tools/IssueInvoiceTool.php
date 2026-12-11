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

#[Name('issue-invoice')]
#[Description('Emette una fattura in bozza: assegna numero progressivo dell\'anno e data di oggi. È un atto fiscale e non si annulla: dopo l\'emissione la fattura non si modifica più (si corregge con una nota di credito). Chiedi conferma all\'utente prima di usarlo.')]
class IssueInvoiceTool extends Tool
{
    use UsesAppRules;

    protected function permission(): Permission
    {
        return Permission::IssueInvoices;
    }

    public function handle(Request $request): ResponseFactory
    {
        $invoice = $this->findInvoice($request);

        Gate::authorize('issue', $invoice);

        $invoice->issue($request->user());

        return Response::structured(InvoiceResource::make($invoice->load(['customer', 'details', 'statusHistory.changedBy']))->resolve());
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice_id' => $schema->integer()->description('Id della bozza da emettere.')->required(),
        ];
    }
}
