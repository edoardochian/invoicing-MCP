<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Mcp\Servers\InvoicingServer;
use App\Mcp\Tools\ChangeInvoiceStatusTool;
use App\Mcp\Tools\CreateCustomerTool;
use App\Mcp\Tools\CreateInvoiceDraftTool;
use App\Mcp\Tools\GetInvoiceTool;
use App\Mcp\Tools\IssueInvoiceTool;
use App\Mcp\Tools\ListCustomersTool;
use App\Mcp\Tools\ListInvoicesTool;
use App\Mcp\Tools\RecordSdiOutcomeTool;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Il server MCP usa le stesse regole dell'API REST: griglia dei permessi, policy, validazione.
 */
class McpServerTest extends TestCase
{
    use RefreshDatabase;

    private const READ_TOOLS = [ListInvoicesTool::class, GetInvoiceTool::class, ListCustomersTool::class];

    private const OPERATOR_TOOLS = [CreateInvoiceDraftTool::class, IssueInvoiceTool::class, ChangeInvoiceStatusTool::class, CreateCustomerTool::class];

    public function test_each_role_sees_only_the_tools_it_is_allowed_to_use(): void
    {
        InvoicingServer::actingAs(User::factory()->viewer()->create())->tools()
            ->assertRegistered(self::READ_TOOLS)
            ->assertNotRegistered([...self::OPERATOR_TOOLS, RecordSdiOutcomeTool::class]);

        InvoicingServer::actingAs(User::factory()->operator()->create())->tools()
            ->assertRegistered([...self::READ_TOOLS, ...self::OPERATOR_TOOLS])
            ->assertNotRegistered(RecordSdiOutcomeTool::class);

        InvoicingServer::actingAs(User::factory()->admin()->create())->tools()
            ->assertRegistered([...self::READ_TOOLS, ...self::OPERATOR_TOOLS, RecordSdiOutcomeTool::class]);
    }

    public function test_a_hidden_tool_is_refused_even_when_called_directly(): void
    {
        $customer = Customer::factory()->create();

        InvoicingServer::actingAs(User::factory()->viewer()->create())
            ->tool(CreateInvoiceDraftTool::class, ['customer_id' => $customer->id, 'document_type' => 'TD01', 'details' => [$this->line()]])
            ->assertHasErrors();

        $this->assertSame(0, Invoice::count());
    }

    public function test_create_draft_computes_totals_on_the_server(): void
    {
        $customer = Customer::factory()->create();

        InvoicingServer::actingAs(User::factory()->operator()->create())
            ->tool(CreateInvoiceDraftTool::class, [
                'customer_id' => $customer->id,
                'document_type' => 'TD01',
                'details' => [
                    $this->line(['quantity' => 2, 'unit_price' => 100]),
                    $this->line(['quantity' => 1, 'unit_price' => 50, 'vat_rate' => 0, 'vat_nature' => 'N2.2']),
                ],
            ])
            ->assertOk()
            ->assertStructuredContentPath('status', 'draft')
            ->assertStructuredContentPath('taxable_amount', '250.00')
            ->assertStructuredContentPath('vat_amount', '44.00')
            ->assertStructuredContentPath('total_amount', '294.00')
            ->assertStructuredContentCount(2, 'details');

        $this->assertSame(InvoiceStatus::Draft, Invoice::sole()->status);
    }

    public function test_create_draft_reuses_the_api_validation(): void
    {
        InvoicingServer::actingAs(User::factory()->operator()->create())
            ->tool(CreateInvoiceDraftTool::class, [
                'customer_id' => Customer::factory()->create()->id,
                'document_type' => 'TD01',
                'details' => [$this->line(['vat_rate' => 0])],
            ])
            ->assertHasErrors(['natura']);

        $this->assertSame(0, Invoice::count());
    }

    public function test_issue_assigns_the_next_number_and_refuses_non_drafts(): void
    {
        $draft = Invoice::factory()->create();
        $operator = User::factory()->operator()->create();

        InvoicingServer::actingAs($operator)
            ->tool(IssueInvoiceTool::class, ['invoice_id' => $draft->id])
            ->assertOk()
            ->assertStructuredContentPath('status', 'issued')
            ->assertStructuredContentPath('number', '1');

        InvoicingServer::actingAs($operator)
            ->tool(IssueInvoiceTool::class, ['invoice_id' => $draft->id])
            ->assertHasErrors(['Solo le fatture in bozza possono essere emesse.']);
    }

    public function test_unknown_invoices_give_a_readable_error(): void
    {
        InvoicingServer::actingAs(User::factory()->viewer()->create())
            ->tool(GetInvoiceTool::class, ['invoice_id' => 999])
            ->assertHasErrors(['Fattura non trovata.']);
    }

    public function test_status_changes_follow_the_state_machine(): void
    {
        $invoice = Invoice::factory()->issued()->create();
        $operator = User::factory()->operator()->create();

        InvoicingServer::actingAs($operator)
            ->tool(ChangeInvoiceStatusTool::class, ['invoice_id' => $invoice->id, 'status' => 'draft'])
            ->assertHasErrors();

        InvoicingServer::actingAs($operator)
            ->tool(ChangeInvoiceStatusTool::class, ['invoice_id' => $invoice->id, 'status' => 'paid', 'reason' => 'Bonifico ricevuto'])
            ->assertOk()
            ->assertStructuredContentPath('status', 'paid');

        $this->assertSame('Bonifico ricevuto', $invoice->statusHistory()->latest('id')->first()->reason);
    }

    public function test_only_admins_record_sdi_outcomes(): void
    {
        $invoice = Invoice::factory()->issued()->create();

        InvoicingServer::actingAs(User::factory()->operator()->create())
            ->tool(RecordSdiOutcomeTool::class, ['invoice_id' => $invoice->id, 'sdi_status' => 'sent'])
            ->assertHasErrors();

        InvoicingServer::actingAs(User::factory()->admin()->create())
            ->tool(RecordSdiOutcomeTool::class, ['invoice_id' => $invoice->id, 'sdi_status' => 'sent'])
            ->assertOk()
            ->assertStructuredContentPath('sdi_status', 'sent');
    }

    public function test_list_tools_filter_and_search(): void
    {
        Customer::factory()->create(['company_name' => 'Rossi Srl']);
        Customer::factory()->create(['company_name' => 'Bianchi Spa']);
        Invoice::factory()->count(2)->create();
        Invoice::factory()->issued()->create();
        $viewer = User::factory()->viewer()->create();

        InvoicingServer::actingAs($viewer)
            ->tool(ListCustomersTool::class, ['search' => 'rossi'])
            ->assertOk()
            ->assertStructuredContentPath('total', 1)
            ->assertStructuredContentPath('customers.0.company_name', 'Rossi Srl');

        InvoicingServer::actingAs($viewer)
            ->tool(ListInvoicesTool::class, ['status' => 'draft'])
            ->assertOk()
            ->assertStructuredContentPath('total', 2);
    }

    public function test_create_customer_normalizes_codes_like_the_api(): void
    {
        InvoicingServer::actingAs(User::factory()->operator()->create())
            ->tool(CreateCustomerTool::class, [
                'company_name' => 'Rossi Srl',
                'vat_number' => '012 345 678 90',
                'sdi_code' => 'abc1234',
                'address' => 'Via Roma',
                'postal_code' => '20121',
                'city' => 'Milano',
                'province' => 'mi',
            ])
            ->assertOk()
            ->assertStructuredContentPath('vat_number', '01234567890')
            ->assertStructuredContentPath('sdi_code', 'ABC1234')
            ->assertStructuredContentPath('province', 'MI');
    }

    public function test_the_http_endpoint_requires_a_token_of_this_tenant(): void
    {
        $initialize = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1.0'],
        ]];

        $this->postJson(route('mcp'), $initialize)->assertUnauthorized();

        $token = User::factory()->viewer()->create()->createToken('mcp')->plainTextToken;

        $this->withToken($token)
            ->postJson(route('mcp'), $initialize)
            ->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'Fatturazione');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function line(array $overrides = []): array
    {
        return [
            'description' => 'Consulenza',
            'quantity' => 1,
            'unit_price' => 100,
            'vat_rate' => 22,
            ...$overrides,
        ];
    }
}
