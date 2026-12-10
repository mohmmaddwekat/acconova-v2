<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InventoryTransferRequestsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    private int $productId;

    private int $sourceId;

    private int $destinationId;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->owner, $this->organization] = $this->workspace('Transfers workspace');
        $this->actingInWorkspace($this->owner, $this->organization);

        $this->productId = $this->trackedProduct('Transfer Product', 10);
        $this->sourceId = $this->warehouse('Source');
        $this->destinationId = $this->warehouse('Destination');
        $this->openingStock($this->productId, $this->sourceId, '10');
    }

    public function test_rejected_request_never_touches_stock_and_cannot_be_shipped(): void
    {
        $id = $this->request('4');

        $this->transition($id, 'reject')->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->transition($id, 'ship')->assertStatus(422);
        $this->transition($id, 'receive')->assertStatus(422);

        $this->assertBalance($this->sourceId, '10.0000', '0.0000');
        $this->assertDatabaseMissing('inventory_balances', [
            'product_id' => $this->productId,
            'warehouse_id' => $this->destinationId,
        ]);
    }

    public function test_steps_cannot_be_skipped_or_repeated(): void
    {
        $id = $this->request('4');

        $this->transition($id, 'ship')->assertStatus(422);
        $this->transition($id, 'receive')->assertStatus(422);

        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'receive')->assertStatus(422);
        $this->transition($id, 'ship')->assertOk();
        $this->transition($id, 'ship')->assertStatus(422);
        $this->transition($id, 'approve')->assertStatus(422);
        $this->transition($id, 'reject')->assertStatus(422);

        $this->transition($id, 'receive')->assertOk()->assertJsonPath('data.status', 'received');
        $this->transition($id, 'receive')->assertStatus(422);

        $this->assertBalance($this->sourceId, '6.0000', '0.0000');
        $this->assertBalance($this->destinationId, '4.0000', '0.0000');
    }

    public function test_shipping_reserves_stock_so_a_second_transfer_cannot_take_the_same_units(): void
    {
        $first = $this->request('7');
        $second = $this->request('7');

        foreach ([$first, $second] as $id) {
            $this->transition($id, 'approve')->assertOk();
        }

        $this->transition($first, 'ship')->assertOk();
        $this->transition($second, 'ship')->assertStatus(422);

        $this->assertBalance($this->sourceId, '10.0000', '7.0000');
        $this->assertDatabaseHas('inventory_transfer_requests', ['id' => $second, 'status' => 'approved']);
    }

    public function test_request_larger_than_stock_is_blocked_at_shipping(): void
    {
        $id = $this->request('25');

        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'ship')->assertStatus(422);

        $this->assertBalance($this->sourceId, '10.0000', '0.0000');
    }

    public function test_fractional_quantity_moves_exactly(): void
    {
        $id = $this->request('0.5');

        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'ship')->assertOk();
        $this->transition($id, 'receive')->assertOk();

        $this->assertBalance($this->sourceId, '9.5000', '0.0000');
        $this->assertBalance($this->destinationId, '0.5000', '0.0000');
    }

    public function test_invalid_requests_are_rejected(): void
    {
        $base = [
            'product_id' => $this->productId,
            'source_warehouse_id' => $this->sourceId,
            'destination_warehouse_id' => $this->destinationId,
            'quantity' => '1',
        ];

        $this->postJson('/api/inventory/transfer-requests', [...$base, 'destination_warehouse_id' => $this->sourceId])
            ->assertStatus(422);

        foreach (['0', '-3', 'abc', ''] as $quantity) {
            $this->postJson('/api/inventory/transfer-requests', [...$base, 'quantity' => $quantity])
                ->assertStatus(422);
        }

        $this->postJson('/api/inventory/transfer-requests', [])->assertStatus(422);

        $untracked = (int) $this->postJson('/api/products', [
            'type' => 'product',
            'name' => 'Untracked Product',
            'sku' => null,
            'unit' => 'unit',
            'unit_price' => '1',
            'cost_price' => '1',
            'tax_rate' => '0',
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/inventory/transfer-requests', [...$base, 'product_id' => $untracked])
            ->assertStatus(422);

        $this->assertDatabaseCount('inventory_transfer_requests', 0);
    }

    public function test_list_filters_by_status_and_rejects_unknown_status(): void
    {
        $pending = $this->request('1');
        $approved = $this->request('1');
        $this->transition($approved, 'approve')->assertOk();

        $this->getJson('/api/inventory/transfer-requests?status=requested')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending);

        $this->getJson('/api/inventory/transfer-requests?status=approved')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $approved);

        $this->getJson('/api/inventory/transfer-requests?status=shipped')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/inventory/transfer-requests?status=all')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/inventory/transfer-requests?status=bogus')->assertStatus(422);
    }

    public function test_permissions_separate_requesting_from_reviewing(): void
    {
        $requester = User::factory()->create();
        $this->customRole($requester, ['inventory.transfer_requests.view', 'inventory.transfer_requests.create']);

        $viewer = User::factory()->create();
        $this->customRole($viewer, ['inventory.transfer_requests.view']);

        $nobody = User::factory()->create();
        $this->customRole($nobody, ['products.view']);

        $existing = $this->request('1');

        $this->actingInWorkspace($nobody, $this->organization);
        $this->getJson('/api/inventory/transfer-requests')->assertForbidden();
        $this->postJson('/api/inventory/transfer-requests', $this->payload('1'))->assertForbidden();
        $this->transition($existing, 'approve')->assertForbidden();

        $this->actingInWorkspace($viewer, $this->organization);
        $this->getJson('/api/inventory/transfer-requests')->assertOk();
        $this->postJson('/api/inventory/transfer-requests', $this->payload('1'))->assertForbidden();

        $this->actingInWorkspace($requester, $this->organization);
        $this->postJson('/api/inventory/transfer-requests', $this->payload('1'))->assertCreated();
        $this->transition($existing, 'approve')->assertForbidden();
        $this->transition($existing, 'ship')->assertForbidden();

        $this->assertDatabaseHas('inventory_transfer_requests', ['id' => $existing, 'status' => 'requested']);
    }

    public function test_other_workspaces_cannot_see_or_use_these_transfers(): void
    {
        $id = $this->request('2');

        [$stranger, $otherOrganization] = $this->workspace('Other workspace');
        $this->actingInWorkspace($stranger, $otherOrganization);

        $this->getJson('/api/inventory/transfer-requests')->assertOk()->assertJsonCount(0, 'data');
        $this->transition($id, 'approve')->assertNotFound();
        $this->postJson('/api/inventory/transfer-requests', $this->payload('1'))->assertNotFound();

        $this->assertDatabaseHas('inventory_transfer_requests', ['id' => $id, 'status' => 'requested']);
    }

    public function test_cancelling_before_shipping_changes_no_stock_and_finished_transfers_cannot_be_cancelled(): void
    {
        $requested = $this->request('3');
        $approved = $this->request('3');
        $this->transition($approved, 'approve')->assertOk();

        $this->transition($requested, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->transition($approved, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertBalance($this->sourceId, '10.0000', '0.0000');

        foreach ([$requested, $approved] as $id) {
            $this->transition($id, 'ship')->assertStatus(422);
            $this->transition($id, 'receive')->assertStatus(422);
            $this->transition($id, 'cancel')->assertStatus(422);
        }

        $received = $this->request('1');
        $this->transition($received, 'approve')->assertOk();
        $this->transition($received, 'ship')->assertOk();
        $this->transition($received, 'receive')->assertOk();
        $this->transition($received, 'cancel')->assertStatus(422);

        $rejected = $this->request('1');
        $this->transition($rejected, 'reject')->assertOk();
        $this->transition($rejected, 'cancel')->assertStatus(422);
    }

    public function test_cancelling_a_shipped_transfer_releases_the_reserved_stock_for_others(): void
    {
        $first = $this->request('8');
        $this->transition($first, 'approve')->assertOk();
        $this->transition($first, 'ship')->assertOk();
        $this->assertBalance($this->sourceId, '10.0000', '8.0000');

        $second = $this->request('8');
        $this->transition($second, 'approve')->assertOk();
        $this->transition($second, 'ship')->assertStatus(422);

        $this->transition($first, 'cancel')->assertOk();
        $this->assertBalance($this->sourceId, '10.0000', '0.0000');
        $this->transition($first, 'receive')->assertStatus(422);

        $this->transition($second, 'ship')->assertOk();
        $this->transition($second, 'receive')->assertOk();
        $this->assertBalance($this->sourceId, '2.0000', '0.0000');
        $this->assertBalance($this->destinationId, '8.0000', '0.0000');
    }

    public function test_only_reviewers_can_cancel(): void
    {
        $id = $this->request('1');
        $this->transition($id, 'approve')->assertOk();

        $requester = User::factory()->create();
        $this->customRole($requester, ['inventory.transfer_requests.view', 'inventory.transfer_requests.create']);

        $this->actingInWorkspace($requester, $this->organization);
        $this->transition($id, 'cancel')->assertForbidden();
        $this->assertDatabaseHas('inventory_transfer_requests', ['id' => $id, 'status' => 'approved']);
    }

    public function test_stock_that_disappears_before_shipping_blocks_it_and_adding_stock_unblocks_it(): void
    {
        $id = $this->request('6');
        $this->transition($id, 'approve')->assertOk();

        $this->postJson("/api/inventory/products/{$this->productId}/adjust", [
            'warehouse_id' => $this->sourceId,
            'quantity' => '-7',
            'note' => 'Sold elsewhere',
        ])->assertOk();
        $this->assertBalance($this->sourceId, '3.0000', '0.0000');

        $this->transition($id, 'ship')->assertStatus(422);
        $this->assertDatabaseHas('inventory_transfer_requests', ['id' => $id, 'status' => 'approved']);
        $this->assertBalance($this->sourceId, '3.0000', '0.0000');

        $this->postJson("/api/inventory/products/{$this->productId}/adjust", [
            'warehouse_id' => $this->sourceId,
            'quantity' => '10',
            'note' => 'Restocked',
        ])->assertOk();

        $this->transition($id, 'ship')->assertOk();
        $this->transition($id, 'receive')->assertOk();
        $this->assertBalance($this->sourceId, '7.0000', '0.0000');
        $this->assertBalance($this->destinationId, '6.0000', '0.0000');
    }

    public function test_source_that_never_held_the_product_cannot_ship(): void
    {
        $emptyWarehouse = $this->warehouse('Never stocked');
        $other = $this->trackedProduct('Never stocked product', 1);

        $id = (int) $this->postJson('/api/inventory/transfer-requests', [
            'product_id' => $other,
            'source_warehouse_id' => $emptyWarehouse,
            'destination_warehouse_id' => $this->destinationId,
            'quantity' => '1',
        ])->assertCreated()->json('data.id');

        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'ship')->assertStatus(422);
        $this->assertDatabaseHas('inventory_transfer_requests', ['id' => $id, 'status' => 'approved']);
    }

    public function test_stock_in_transit_cannot_be_adjusted_away(): void
    {
        $id = $this->request('6');
        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'ship')->assertOk();

        $this->postJson("/api/inventory/products/{$this->productId}/adjust", [
            'warehouse_id' => $this->sourceId,
            'quantity' => '-8',
            'note' => 'Lost',
        ])->assertStatus(422);

        $this->assertBalance($this->sourceId, '10.0000', '6.0000');
        $this->transition($id, 'receive')->assertOk();
        $this->assertBalance($this->sourceId, '4.0000', '0.0000');
    }

    public function test_receiving_records_matching_out_and_in_movements(): void
    {
        $id = $this->request('4');
        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'ship')->assertOk();

        $this->assertDatabaseMissing('stock_movements', ['type' => 'transfer_out']);

        $this->transition($id, 'receive')->assertOk();

        $out = DB::table('stock_movements')->where('type', 'transfer_out')->first();
        $in = DB::table('stock_movements')->where('type', 'transfer_in')->first();

        $this->assertNotNull($out);
        $this->assertNotNull($in);
        $this->assertSame((float) $out->quantity, -4.0);
        $this->assertSame((float) $in->quantity, 4.0);
        $this->assertSame($out->transfer_group_uuid, $in->transfer_group_uuid);
    }

    public function test_receive_fails_safely_when_destination_is_archived_and_cancel_still_frees_the_stock(): void
    {
        $id = $this->request('4');
        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'ship')->assertOk();

        $this->deleteJson("/api/warehouses/{$this->destinationId}")->assertNoContent();

        $this->transition($id, 'receive')->assertStatus(404);
        $this->assertDatabaseHas('inventory_transfer_requests', ['id' => $id, 'status' => 'shipped']);
        $this->assertBalance($this->sourceId, '10.0000', '4.0000');

        $this->transition($id, 'cancel')->assertOk();
        $this->assertBalance($this->sourceId, '10.0000', '0.0000');
    }

    public function test_inventory_tracking_cannot_be_switched_off_while_stock_is_in_transit(): void
    {
        $id = $this->request('4');
        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'ship')->assertOk();

        $this->patchJson("/api/inventory/products/{$this->productId}/settings", [
            'track_inventory' => false,
        ])->assertStatus(422);

        $this->transition($id, 'receive')->assertOk();
        $this->assertBalance($this->sourceId, '6.0000', '0.0000');
        $this->assertBalance($this->destinationId, '4.0000', '0.0000');
    }

    public function test_archiving_the_product_mid_flow_never_strands_reserved_stock(): void
    {
        $id = $this->request('4');
        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'ship')->assertOk();

        $this->deleteJson("/api/products/{$this->productId}");

        $this->transition($id, 'receive');
        $status = DB::table('inventory_transfer_requests')->where('id', $id)->value('status');

        if ($status === 'shipped') {
            $this->assertBalance($this->sourceId, '10.0000', '4.0000');
            $this->transition($id, 'cancel')->assertOk();
            $this->assertBalance($this->sourceId, '10.0000', '0.0000');
        } else {
            $this->assertSame('received', $status);
            $this->assertBalance($this->sourceId, '6.0000', '0.0000');
            $this->assertBalance($this->destinationId, '4.0000', '0.0000');
        }
    }

    public function test_new_requests_cannot_use_archived_products_or_warehouses(): void
    {
        $spare = $this->warehouse('Spare');
        $this->deleteJson("/api/warehouses/{$spare}")->assertNoContent();

        $this->postJson('/api/inventory/transfer-requests', [...$this->payload('1'), 'destination_warehouse_id' => $spare])
            ->assertNotFound();
        $this->postJson('/api/inventory/transfer-requests', [...$this->payload('1'), 'source_warehouse_id' => $spare])
            ->assertNotFound();

        $archivedProduct = $this->trackedProduct('Archived Product', 1);
        $this->deleteJson("/api/products/{$archivedProduct}")->assertSuccessful();
        $this->postJson('/api/inventory/transfer-requests', [...$this->payload('1'), 'product_id' => $archivedProduct])
            ->assertNotFound();

        $this->assertDatabaseCount('inventory_transfer_requests', 0);
    }

    public function test_source_warehouse_holding_shipped_stock_cannot_be_archived(): void
    {
        $id = $this->request('4');
        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'ship')->assertOk();

        $this->deleteJson("/api/warehouses/{$this->sourceId}")->assertStatus(422);
        $this->assertBalance($this->sourceId, '10.0000', '4.0000');
    }

    public function test_quantities_too_small_or_too_precise_are_not_silently_accepted(): void
    {
        $tiny = $this->postJson('/api/inventory/transfer-requests', $this->payload('0.00001'));
        $precise = $this->postJson('/api/inventory/transfer-requests', $this->payload('1.23456'));

        foreach ([$tiny, $precise] as $response) {
            if ($response->status() === 201) {
                $id = (int) $response->json('data.id');
                $stored = (string) DB::table('inventory_transfer_requests')->where('id', $id)->value('quantity');

                $this->assertNotSame('0.0000', $stored, 'A transfer of nothing was stored.');
            } else {
                $response->assertStatus(422);
            }
        }
    }

    public function test_available_stock_in_overview_excludes_shipped_units(): void
    {
        $id = $this->request('4');
        $this->transition($id, 'approve')->assertOk();
        $this->transition($id, 'ship')->assertOk();

        $detail = $this->getJson("/api/inventory/products/{$this->productId}")->assertOk()->json('data');

        $this->assertStringContainsString('"reserved":"4.0000"', json_encode($detail));
    }

    public function test_requester_who_is_also_a_reviewer_can_approve_their_own_request(): void
    {
        $id = $this->request('1');

        $this->transition($id, 'approve')->assertOk();
        $this->assertDatabaseHas('inventory_transfer_requests', [
            'id' => $id,
            'requested_by' => $this->owner->id,
            'approved_by' => $this->owner->id,
        ]);
    }

    public function test_transfers_page_is_reachable_for_the_owner(): void
    {
        $this->get('/app/inventory/transfers')->assertOk();
    }

    /** @return array<string, mixed> */
    private function payload(string $quantity): array
    {
        return [
            'product_id' => $this->productId,
            'source_warehouse_id' => $this->sourceId,
            'destination_warehouse_id' => $this->destinationId,
            'quantity' => $quantity,
        ];
    }

    private function request(string $quantity): int
    {
        return (int) $this->postJson('/api/inventory/transfer-requests', $this->payload($quantity))
            ->assertCreated()
            ->json('data.id');
    }

    private function transition(int $id, string $action): TestResponse
    {
        return $this->patchJson("/api/inventory/transfer-requests/{$id}", ['action' => $action]);
    }

    private function assertBalance(int $warehouseId, string $onHand, string $reserved): void
    {
        $this->assertDatabaseHas('inventory_balances', [
            'product_id' => $this->productId,
            'warehouse_id' => $warehouseId,
            'on_hand' => $onHand,
            'reserved' => $reserved,
        ]);
    }

    /** @return array{0: User, 1: Organization} */
    private function workspace(string $name): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => $name]);
        $organization->users()->attach($user->id, ['role' => 'owner']);

        return [$user, $organization];
    }

    private function actingInWorkspace(User $user, Organization $organization): void
    {
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
    }

    /** @param  list<string>  $permissions */
    private function customRole(User $user, array $permissions): void
    {
        $roleId = (int) DB::table('workspace_roles')->insertGetId([
            'organization_id' => $this->organization->id,
            'name' => 'Role '.$user->id,
            'base_role' => 'employee',
            'is_custom' => true,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->organization->users()->attach($user->id, [
            'role' => 'employee',
            'workspace_role_id' => $roleId,
        ]);
    }

    private function trackedProduct(string $name, int $threshold): int
    {
        $id = (int) $this->postJson('/api/products', [
            'type' => 'product',
            'name' => $name,
            'sku' => null,
            'unit' => 'unit',
            'unit_price' => '10',
            'cost_price' => '5',
            'tax_rate' => '0',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/inventory/products/{$id}/settings", [
            'track_inventory' => true,
            'low_stock_threshold' => (string) $threshold,
        ])->assertOk();

        return $id;
    }

    private function warehouse(string $name): int
    {
        return (int) $this->postJson('/api/warehouses', ['name' => $name])->assertCreated()->json('data.id');
    }

    private function openingStock(int $productId, int $warehouseId, string $quantity): void
    {
        $this->postJson("/api/inventory/products/{$productId}/opening-stock", [
            'warehouse_id' => $warehouseId,
            'quantity' => $quantity,
        ])->assertOk();
    }
}
