<?php

namespace App\Mcp\Tools;

use App\Enums\InvoiceStatus;
use App\Enums\Permission;
use App\Http\Requests\ChangeInvoiceStatusRequest;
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

#[Name('change-invoice-status')]
#[Description('Cambia lo stato di una fattura emessa (es. pagata, scaduta, contestata). Sono ammessi solo i passaggi in allowed_statuses di get-invoice.')]
class ChangeInvoiceStatusTool extends Tool
{
    use UsesAppRules;

    protected function permission(): Permission
    {
        return Permission::ChangeInvoiceStatus;
    }

    public function handle(Request $request): ResponseFactory
    {
        $invoice = $this->findInvoice($request);

        $validated = $this->validateWith(ChangeInvoiceStatusRequest::class, $request->all(), ['invoice' => $invoice]);

        $invoice->transitionTo($validated->enum('status', InvoiceStatus::class), $request->user(), $validated->validated('reason'));

        return Response::structured(InvoiceResource::make($invoice->load(['customer', 'details', 'statusHistory.changedBy']))->resolve());
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice_id' => $schema->integer()->required(),
            'status' => $schema->string()->enum(array_column(InvoiceStatus::cases(), 'value'))->description('Nuovo stato.')->required(),
            'reason' => $schema->string()->description('Motivazione, finisce nello storico.'),
        ];
    }
}
