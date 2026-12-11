<?php

namespace App\Mcp\Tools;

use App\Enums\Permission;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Mcp\Tools\Concerns\UsesAppRules;
use App\Models\Customer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('create-customer')]
#[Description('Crea un cliente. Azienda: company_name. Persona fisica: first_name + last_name. Serve almeno uno tra vat_number e tax_code. Per i clienti italiani province è obbligatoria.')]
class CreateCustomerTool extends Tool
{
    use UsesAppRules;

    protected function permission(): Permission
    {
        return Permission::ManageCustomers;
    }

    public function handle(Request $request): ResponseFactory
    {
        $validated = $this->validateWith(StoreCustomerRequest::class, $request->all());

        $customer = Customer::create($validated->validated());

        return Response::structured(CustomerResource::make($customer->loadCount('invoices'))->resolve());
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'company_name' => $schema->string()->description('Ragione sociale (solo aziende).'),
            'first_name' => $schema->string()->description('Nome (solo persone fisiche).'),
            'last_name' => $schema->string()->description('Cognome (solo persone fisiche).'),
            'vat_country' => $schema->string()->description('Paese della partita IVA, 2 lettere (default IT).'),
            'vat_number' => $schema->string()->description('Partita IVA: per l\'Italia 11 cifre.'),
            'tax_code' => $schema->string()->description('Codice fiscale.'),
            'sdi_code' => $schema->string()->description('Codice destinatario SDI, 7 caratteri ("0000000" per i privati).'),
            'pec' => $schema->string()->description('PEC.'),
            'address' => $schema->string()->description('Via o piazza.')->required(),
            'street_number' => $schema->string(),
            'postal_code' => $schema->string()->description('CAP, 5 cifre.')->required(),
            'city' => $schema->string()->required(),
            'province' => $schema->string()->description('Sigla della provincia, es. MI.'),
            'country' => $schema->string()->description('Nazione, 2 lettere (default IT).'),
        ];
    }
}
