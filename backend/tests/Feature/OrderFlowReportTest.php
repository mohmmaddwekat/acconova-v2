<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OrderFlowReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_current_order_flow_values_and_counts_exclude_drafts_and_cancelled_and_keep_currencies_separate(): void
    {
        [$owner, $organization, $supplier] = $this->workspace('Main');
        $this->order($organization, $supplier, 'PO-1', 'ILS', 'partial_invoiced', 10, 6, 2, 20, today()->subDay()->toDateString());
        $this->order($organization, $supplier, 'PO-2', 'USD', 'confirmed', 5, 0, 0, 10, null);
        $this->order($organization, $supplier, 'PO-3', 'ILS', 'draft', 10, 0, 0, 100, null);
        $this->order($organization, $supplier, 'PO-4', 'ILS', 'cancelled', 10, 0, 0, 100, null);
        $this->order($organization, $supplier, 'PO-5', 'ILS', 'invoiced', 4, 4, 4, 5, today()->toDateString());

        $path = '/api/reports/order-flow/purchases?from='.today()->subDays(10)->toDateString().'&to='.today()->toDateString();
        $response = $this->getJson($path)->assertOk()
            ->assertJsonPath('data.totals.active_orders', 3)
            ->assertJsonPath('data.totals.awaiting', 2)
            ->assertJsonPath('data.totals.overdue', 1)
            ->assertJsonPath('data.totals.uninvoiced', 1)
            ->assertJsonPath('data.totals.without_expected_date', 1)
            ->assertJsonPath('data.statuses.draft', 1)
            ->assertJsonPath('data.statuses.cancelled', 1)
            ->assertJsonPath('data.rows.0.number', 'PO-1')
            ->assertJsonPath('data.rows.0.overdue', true)
            ->assertJsonCount(2, 'data.currencies')->assertJsonCount(3, 'data.rows');

        $this->assertEquals(220, $response->json('data.currencies.0.ordered_value'));
        $this->assertEquals(80, $response->json('data.currencies.0.awaiting_value'));
        $this->assertEquals(80, $response->json('data.currencies.0.overdue_value'));
        $this->assertEquals(80, $response->json('data.currencies.0.uninvoiced_value'));
        $this->assertEquals(50, $response->json('data.currencies.1.awaiting_value'));

        // A separate workspace never sees the first one's orders.
        [$other, $foreign, $otherSupplier] = $this->workspace('Other');
        $this->order($foreign, $otherSupplier, 'FOREIGN', 'ILS', 'confirmed', 1, 0, 0, 999, null);
        $this->getJson($path)->assertOk()->assertJsonPath('data.totals.active_orders', 1)
            ->assertJsonPath('data.rows.0.number', 'FOREIGN')->assertJsonCount(1, 'data.rows');

        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson($path)->assertForbidden();
    }

    private function workspace(string $name): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => $name]);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $supplier = (int) $this->postJson('/api/parties', [
            'type' => 'company', 'company_name' => $name.' supplier', 'roles' => ['supplier'],
        ])->assertCreated()->json('data.id');

        return [$user, $organization, $supplier];
    }

    private function order(Organization $organization, int $party, string $number, string $currency, string $status, int $quantity, int $fulfilled, int $invoiced, int $price, ?string $expected): void
    {
        $id = DB::table('trade_documents')->insertGetId([
            'organization_id' => $organization->id, 'party_id' => $party,
            'kind' => 'purchase_order', 'number' => $number, 'status' => $status,
            'issue_date' => today()->subDays(2)->toDateString(), 'expected_on' => $expected,
            'currency' => $currency, 'total' => $quantity * $price, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trade_document_lines')->insert([
            'organization_id' => $organization->id, 'trade_document_id' => $id,
            'description' => 'Test item', 'quantity' => $quantity, 'unit_price' => $price,
            'fulfilled_quantity' => $fulfilled, 'invoiced_quantity' => $invoiced, 'affects_inventory' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
