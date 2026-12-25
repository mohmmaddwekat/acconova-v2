<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pins delivery / receipt tracking on issued invoices.
 */
class DocumentFulfillmentEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::factory()->create();
        $this->organization = Organization::create(['name' => 'Fulfillment Co']);
        $this->organization->users()->attach($this->owner->id, ['role' => 'owner']);
        $this->actingAs($this->owner)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);
    }

    /**
     * @return array{0: int, 1: int} the document and its first line
     */
    private function invoice(string $kind = 'sale_invoice', bool $issue = true, bool $inventory = true): array
    {
        $party = $this->postJson('/api/parties', ['type' => 'company', 'company_name' => 'Buyer', 'roles' => ['customer', 'supplier']])->assertCreated()->json('data.id');
        $id = $this->postJson('/api/finance/documents', [
            'kind' => $kind, 'party_id' => $party,
            'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(10)->toDateString(),
            'activity_type' => 'services', 'market_type' => 'local', 'currency' => 'ILS', 'exchange_rate' => '1', 'shipping_total' => '0',
            'lines' => [
                ['description' => 'Widget', 'quantity' => '10', 'unit' => 'pcs', 'unit_price' => '5', 'discount_percent' => '0', 'tax_rate' => '0', 'affects_inventory' => false],
                ['description' => 'Consulting', 'quantity' => '1', 'unit' => 'service', 'unit_price' => '50', 'discount_percent' => '0', 'tax_rate' => '0', 'affects_inventory' => false],
            ],
        ])->assertCreated()->json('data.id');

        $line = (int) DB::table('financial_document_lines')->where('financial_document_id', $id)->orderBy('id')->value('id');

        if ($inventory) {
            DB::table('financial_document_lines')->where('id', $line)->update(['affects_inventory' => true]);
        }

        if ($issue) {
            $this->postJson("/api/finance/documents/{$id}/issue", ['acknowledge_warnings' => false])->assertOk();
        }

        return [$id, $line];
    }

    public function test_sale_deliveries_are_tracked_per_inventory_line_until_complete(): void
    {
        [$document, $line] = $this->invoice();

        $summary = $this->getJson("/api/finance/documents/{$document}/fulfillments")->assertOk()->json('data');
        $this->assertSame('delivery', $summary['mode']);
        $this->assertCount(1, $summary['lines']);
        $this->assertSame(['line_id' => $line, 'status' => 'pending', 'fulfilled_quantity' => '0.0000', 'remaining_quantity' => '10.0000'], [
            'line_id' => $summary['lines'][0]['line_id'],
            'status' => $summary['lines'][0]['status'],
            'fulfilled_quantity' => $summary['lines'][0]['fulfilled_quantity'],
            'remaining_quantity' => $summary['lines'][0]['remaining_quantity'],
        ]);
        $this->assertSame('Widget', $summary['lines'][0]['description']);

        $partial = $this->postJson("/api/finance/documents/{$document}/fulfillments", [
            'line_id' => $line, 'quantity' => '4', 'occurred_on' => now()->toDateString(), 'note' => ' First batch ',
        ])->assertCreated()->json('data.lines.0');
        $this->assertSame('partial', $partial['status']);
        $this->assertSame('6.0000', $partial['remaining_quantity']);
        $this->assertSame('First batch', $partial['events'][0]['note']);
        $this->assertSame($this->owner->id, $partial['events'][0]['created_by']);

        $complete = $this->postJson("/api/finance/documents/{$document}/fulfillments", [
            'line_id' => $line, 'quantity' => '6', 'occurred_on' => now()->toDateString(),
        ])->assertCreated()->json('data.lines.0');
        $this->assertSame('complete', $complete['status']);
        $this->assertCount(2, $complete['events']);

        $this->postJson("/api/finance/documents/{$document}/fulfillments", [
            'line_id' => $line, 'quantity' => '1', 'occurred_on' => now()->toDateString(),
        ])->assertStatus(422);

        $eventId = $complete['events'][0]['id'];
        $this->deleteJson("/api/finance/documents/{$document}/fulfillments/{$eventId}")->assertOk()->assertExactJson(['ok' => true]);
        $this->assertSame('partial', $this->getJson("/api/finance/documents/{$document}/fulfillments")->json('data.lines.0.status'));
        $this->deleteJson("/api/finance/documents/{$document}/fulfillments/{$eventId}")->assertNotFound();
    }

    public function test_purchase_invoices_track_receipts(): void
    {
        [$document] = $this->invoice('purchase_invoice');

        $this->assertSame('receipt', $this->getJson("/api/finance/documents/{$document}/fulfillments")->assertOk()->json('data.mode'));
    }

    public function test_only_issued_invoices_and_inventory_lines_can_be_fulfilled(): void
    {
        [$draft, $draftLine] = $this->invoice(issue: false);
        [$issued, $serviceLine] = $this->invoice(inventory: false);
        [$other] = $this->invoice();
        $foreignLine = (int) DB::table('financial_document_lines')->where('financial_document_id', $other)->value('id');
        $today = now()->toDateString();

        $this->postJson("/api/finance/documents/{$draft}/fulfillments", ['line_id' => $draftLine, 'quantity' => '1', 'occurred_on' => $today])->assertStatus(422);
        $this->postJson("/api/finance/documents/{$issued}/fulfillments", ['line_id' => $serviceLine, 'quantity' => '1', 'occurred_on' => $today])->assertStatus(422);
        $this->postJson("/api/finance/documents/{$issued}/fulfillments", ['line_id' => $foreignLine, 'quantity' => '1', 'occurred_on' => $today])->assertNotFound();
        $this->postJson("/api/finance/documents/{$issued}/fulfillments", ['line_id' => $serviceLine, 'quantity' => '0', 'occurred_on' => 'yesterday'])
            ->assertStatus(422)->assertJsonValidationErrors(['quantity', 'occurred_on']);
        $this->getJson('/api/finance/documents/999999/fulfillments')->assertNotFound();
    }

    public function test_viewers_cannot_record_and_other_workspaces_cannot_see_documents(): void
    {
        [$document, $line] = $this->invoice();

        $stranger = User::factory()->create();
        $foreign = Organization::create(['name' => 'Other Co']);
        $foreign->users()->attach($stranger->id, ['role' => 'owner']);
        $this->actingAs($stranger)->withSession([OrganizationAccess::SESSION_KEY => $foreign->id]);
        $this->getJson("/api/finance/documents/{$document}/fulfillments")->assertNotFound();
        $this->postJson("/api/finance/documents/{$document}/fulfillments", ['line_id' => $line, 'quantity' => '1', 'occurred_on' => now()->toDateString()])->assertNotFound();
    }
}
