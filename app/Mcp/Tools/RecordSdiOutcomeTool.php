<?php

namespace App\Mcp\Tools;

use App\Enums\Permission;
use App\Enums\SdiStatus;
use App\Http\Requests\ChangeInvoiceSdiStatusRequest;
use App\Http\Resources\InvoiceResource;
use App\Mcp\Tools\Concerns\UsesAppRules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('record-sdi-outcome')]
#[Description('Registra a mano un esito della trasmissione allo SDI (simulazione: l\'integrazione reale con lo SDI non esiste ancora). Sono ammessi solo i passaggi in allowed_sdi_statuses di get-invoice.')]
class RecordSdiOutcomeTool extends Tool
{
    use UsesAppRules;

    protected function permission(): Permission
    {
        return Permission::ChangeInvoiceSdiStatus;
    }

    public function handle(Request $request): ResponseFactory
    {
        $invoice = $this->findInvoice($request);

        $validated = $this->validateWith(ChangeInvoiceSdiStatusRequest::class, $request->all(), ['invoice' => $invoice]);

        $invoice->transitionSdiTo($validated->enum('sdi_status', SdiStatus::class), $request->user(), $validated->validated('reason'));

        return Response::structured(InvoiceResource::make($invoice->load(['customer', 'details', 'statusHistory.changedBy']))->resolve());
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice_id' => $schema->integer()->required(),
            'sdi_status' => $schema->string()->enum(array_column(SdiStatus::cases(), 'value'))->description('Esito SDI.')->required(),
            'reason' => $schema->string()->description('Motivazione, finisce nello storico.'),
        ];
    }
}
