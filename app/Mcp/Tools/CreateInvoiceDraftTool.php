<?php

namespace App\Mcp\Tools;

use App\Enums\Permission;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Mcp\Tools\Concerns\UsesAppRules;
use App\Models\Invoice;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('create-invoice-draft')]
#[Description('Crea una fattura in bozza per un cliente esistente. I totali li calcola il server. La bozza non ha numero: lo riceve con issue-invoice. Con aliquota IVA 0 serve vat_nature (es. N2.2).')]
class CreateInvoiceDraftTool extends Tool
{
    use UsesAppRules;

    protected function permission(): Permission
    {
        return Permission::ManageInvoices;
    }

    public function handle(Request $request): ResponseFactory
    {
        $validated = $this->validateWith(StoreInvoiceRequest::class, $request->all());

        $invoice = Invoice::createDraft($validated->safe()->except('details'), $validated->validated('details'), $request->user());

        return Response::structured(InvoiceResource::make($invoice->load(['customer', 'details', 'statusHistory.changedBy']))->resolve());
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->description('Id del cliente (vedi list-customers).')->required(),
            'document_type' => $schema->string()->enum(StoreInvoiceRequest::DOCUMENT_TYPES)->description('Tipo documento FatturaPA: TD01 fattura, TD04 nota di credito…')->required(),
            'due_date' => $schema->string()->description('Scadenza, formato YYYY-MM-DD.'),
            'notes' => $schema->string()->description('Note libere, massimo 2000 caratteri.'),
            'details' => $schema->array()->min(1)->items($schema->object([
                'description' => $schema->string()->required(),
                'quantity' => $schema->number()->description('Maggiore di 0, fino a 4 decimali.')->required(),
                'unit_of_measure' => $schema->string()->description('Es. h, gg, pz.'),
                'unit_price' => $schema->number()->description('Prezzo unitario senza IVA.')->required(),
                'discount_percentage' => $schema->number()->description('Sconto in percentuale, 0-100.'),
                'vat_rate' => $schema->number()->description('Aliquota IVA in percentuale, es. 22.')->required(),
                'vat_nature' => $schema->string()->enum(StoreInvoiceRequest::VAT_NATURES)->description('Obbligatoria solo se vat_rate è 0.'),
            ]))->description('Righe della fattura, almeno una.')->required(),
        ];
    }
}
