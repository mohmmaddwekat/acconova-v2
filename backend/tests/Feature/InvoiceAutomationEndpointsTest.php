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
 * Pins invoice templates and recurring invoice profiles: saving from an
 * invoice, listing, drafting from a template, pausing and deleting.
 */
class InvoiceAutomationEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->organization = Organization::create(['name' => 'Automation Co']);
        $this->signInAs('owner');
    }

    private function signInAs(string $role): User
    {
        $user = User::factory()->create();
        $this->organization->users()->attach($user->id, ['role' => $role]);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);

        return $user;
    }

    private function invoice(string $kind = 'sale_invoice'): int
    {
        $role = $kind === 'sale_invoice' ? 'customer' : 'supplier';
        $party = (int) $this->postJson('/api/parties', ['type' => 'company', 'company_name' => 'Acme '.$kind, 'roles' => [$role]])->assertCreated()->json('data.id');

        return (int) $this->postJson('/api/finance/documents', [
            'kind' => $kind,
            'party_id' => $party,
            'issue_date' => '2026-09-20',
            'due_date' => '2026-09-20',
            'activity_type' => 'services',
            'market_type' => 'local',
            'currency' => 'ILS',
            'exchange_rate' => '1',
            'shipping_total' => '0',
            'lines' => [['description' => 'Service', 'quantity' => '1', 'unit' => 'service', 'unit_price' => '100', 'discount_percent' => '0', 'tax_rate' => '0', 'affects_inventory' => false]],
        ])->assertCreated()->json('data.id');
    }

    public function test_templates_can_be_saved_listed_drafted_and_deleted(): void
    {
        $document = $this->invoice();

        $this->postJson("/api/finance/documents/{$document}/templates", ['name' => ' Monthly '])->assertCreated()->assertJsonPath('ok', true);
        $this->postJson("/api/finance/documents/{$document}/templates", [])->assertStatus(422)->assertJsonValidationErrors('name');

        $list = $this->getJson('/api/finance/invoice-automation')->assertOk();
        $this->assertCount(1, $list->json('data.templates'));
        $this->assertSame('Monthly', $list->json('data.templates.0.name'));
        $template = $list->json('data.templates.0.id');

        $this->postJson("/api/finance/documents/{$document}/templates", ['name' => 'Monthly'])->assertCreated();
        $this->assertSame(1, DB::table('invoice_templates')->count());

        $draft = $this->postJson("/api/finance/invoice-templates/{$template}/create-draft")->assertCreated()->assertJsonPath('data.kind', 'sale_invoice');
        $this->assertSame('/app/invoices/sales/'.$draft->json('data.id'), $draft->json('data.url'));
        $this->assertDatabaseHas('financial_documents', ['id' => $draft->json('data.id'), 'status' => 'draft']);

        $this->deleteJson("/api/finance/invoice-templates/{$template}")->assertOk()->assertExactJson(['ok' => true]);
        $this->assertSame(0, DB::table('invoice_templates')->count());
        $this->deleteJson("/api/finance/invoice-templates/{$template}")->assertNotFound();
    }

    public function test_recurring_profiles_are_validated_paused_and_deleted(): void
    {
        $document = $this->invoice();
        $payload = ['name' => 'Rent', 'frequency' => 'monthly', 'next_run_on' => now()->addDay()->toDateString()];

        $this->postJson("/api/finance/documents/{$document}/recurring", [...$payload, 'next_run_on' => '2020-01-01'])->assertStatus(422)->assertJsonValidationErrors('next_run_on');
        $this->postJson("/api/finance/documents/{$document}/recurring", [...$payload, 'frequency' => 'daily'])->assertStatus(422)->assertJsonValidationErrors('frequency');
        $this->postJson("/api/finance/documents/{$document}/recurring", [...$payload, 'ends_on' => '2020-01-01'])->assertStatus(422)->assertJsonValidationErrors('ends_on');

        $id = $this->postJson("/api/finance/documents/{$document}/recurring", $payload)->assertCreated()->json('id');
        $this->assertDatabaseHas('recurring_invoice_profiles', ['id' => $id, 'interval' => 1, 'active' => true, 'kind' => 'sale_invoice']);

        $this->patchJson("/api/finance/recurring-invoices/{$id}", ['active' => false])->assertOk();
        $this->assertDatabaseHas('recurring_invoice_profiles', ['id' => $id, 'active' => false]);
        $this->patchJson("/api/finance/recurring-invoices/{$id}", [])->assertStatus(422)->assertJsonValidationErrors('active');

        $this->assertCount(1, $this->getJson('/api/finance/invoice-automation')->json('data.recurring'));

        $this->deleteJson("/api/finance/recurring-invoices/{$id}")->assertOk();
        $this->assertDatabaseMissing('recurring_invoice_profiles', ['id' => $id]);
    }

    public function test_listing_filters_by_kind_and_respects_permissions_and_workspaces(): void
    {
        $sale = $this->invoice();
        $purchase = $this->invoice('purchase_invoice');
        $this->postJson("/api/finance/documents/{$sale}/templates", ['name' => 'Sale'])->assertCreated();
        $this->postJson("/api/finance/documents/{$purchase}/templates", ['name' => 'Purchase'])->assertCreated();

        $this->assertCount(2, $this->getJson('/api/finance/invoice-automation')->json('data.templates'));
        $this->assertSame(['Purchase'], array_column($this->getJson('/api/finance/invoice-automation?kind=purchase_invoice')->json('data.templates'), 'name'));
        $this->getJson('/api/finance/invoice-automation?kind=bogus')->assertStatus(422);

        $this->signInAs('employee');
        $this->postJson("/api/finance/documents/{$sale}/templates", ['name' => 'Nope'])->assertForbidden();
        $this->getJson('/api/finance/invoice-automation?kind=sale_invoice')->assertForbidden();

        $stranger = User::factory()->create();
        $other = Organization::create(['name' => 'Other Co']);
        $other->users()->attach($stranger->id, ['role' => 'owner']);
        $this->actingAs($stranger)->withSession([OrganizationAccess::SESSION_KEY => $other->id]);
        $this->postJson("/api/finance/documents/{$sale}/recurring", ['name' => 'X', 'frequency' => 'weekly', 'next_run_on' => now()->addDay()->toDateString()])->assertNotFound();
        $this->assertSame([], $this->getJson('/api/finance/invoice-automation')->json('data.templates'));
    }
}
