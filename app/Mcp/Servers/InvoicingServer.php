<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\ChangeInvoiceStatusTool;
use App\Mcp\Tools\CreateCustomerTool;
use App\Mcp\Tools\CreateInvoiceDraftTool;
use App\Mcp\Tools\GetInvoiceTool;
use App\Mcp\Tools\IssueInvoiceTool;
use App\Mcp\Tools\ListCustomersTool;
use App\Mcp\Tools\ListInvoicesTool;
use App\Mcp\Tools\RecordSdiOutcomeTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * Server MCP del gestionale: un agente AI lavora su clienti e fatture di un'azienda.
 *
 * Risponde su http://<dominio-del-tenant>/mcp (routes/tenant.php), quindi ogni azienda ha il suo
 * e vede solo i propri dati. Ci si autentica con lo stesso token Bearer dell'API REST
 * (POST /api/v1/login) e l'agente ha esattamente i permessi del ruolo dell'utente: i tool
 * non consentiti non compaiono nemmeno nell'elenco.
 */
#[Name('Fatturazione')]
#[Version('1.0.0')]
#[Instructions(<<<'TEXT'
    Gestionale di fatturazione elettronica italiana (FatturaPA) di una singola azienda.
    Flusso tipico: list-customers per trovare il cliente (o create-customer), poi
    create-invoice-draft per la bozza, get-invoice per controllarla, issue-invoice
    per emetterla. L'emissione assegna il numero fiscale e non si può annullare: chiedi sempre
    conferma all'utente prima di emettere. Importi in euro; i totali li calcola il server.
    Vedi solo gli strumenti che il ruolo del tuo utente consente.
    TEXT)]
class InvoicingServer extends Server
{
    protected array $tools = [
        ListInvoicesTool::class,
        GetInvoiceTool::class,
        CreateInvoiceDraftTool::class,
        IssueInvoiceTool::class,
        ChangeInvoiceStatusTool::class,
        RecordSdiOutcomeTool::class,
        ListCustomersTool::class,
        CreateCustomerTool::class,
    ];

    protected array $resources = [
        //
    ];

    protected array $prompts = [
        //
    ];
}
