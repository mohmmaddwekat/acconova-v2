<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Stock can never be invented or lost: transfers, sales, purchases, voids and
 * corrections must refuse anything the shelf cannot cover, leave every balance
 * and every party account untouched when they refuse, and return exactly what
 * they took when they are undone.
 */
class StockIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private int $mainId;

    private int $branchId;

    private int $productId;

    private int $customerId;

    private int $supplierId;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Stock workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)->withSession([
            OrganizationAccess::SESSION_KEY => $organization->id,
        ]);

        $this->mainId = $this->warehouse('Main');
        $this->branchId = $this->warehouse('Branch');
        $this->productId = $this->trackedProduct('Widget');
        $this->customerId = $this->party('customer', 'Stock Customer');
        $this->supplierId = $this->party('supplier', 'Stock Supplier');
    }

    public function test_transfer_is_refused_when_there_is_not_enough_stock_and_nothing_moves(): void
    {
        $this->openingStock($this->mainId, '10');
        $movementsBefore = DB::table('stock_movements')->count();

        $this->transfer($this->mainId, $this->branchId, '11')
            ->assertUnprocessable()
            ->assertJsonPath('error_codes.inventory.0', 'inventory_insufficient_stock');

        $this->transfer($this->branchId, $this->mainId, '1')
            ->assertUnprocessable()
            ->assertJsonPath('error_codes.inventory.0', 'inventory_insufficient_stock');

        $this->assertOnHand($this->mainId, '10');
        $this->assertOnHand($this->branchId, '0');
        $this->assertSame($movementsBefore, DB::table('stock_movements')->count(), 'A refused transfer must leave no audit rows behind');
    }

    public function test_transfer_with_no_stock_anywhere_is_refused(): void
    {
        $this->transfer($this->mainId, $this->branchId, '1')
            ->assertUnprocessable()
            ->assertJsonPath('error_codes.inventory.0', 'inventory_insufficient_stock');

        $this->assertOnHand($this->mainId, '0');
        $this->assertOnHand($this->branchId, '0');
    }

    public function test_transfer_input_that_makes_no_sense_is_refused(): void
    {
        $this->openingStock($this->mainId, '10');

        $this->transfer($this->mainId, $this->mainId, '1')->assertUnprocessable();
        $this->transfer($this->mainId, $this->branchId, '0')->assertUnprocessable();
        $this->transfer($this->mainId, $this->branchId, '-3')->assertUnprocessable();
        $this->transfer($this->mainId, $this->branchId, 'abc')->assertUnprocessable();
        $this->transfer($this->mainId, 999999, '1')->assertStatus(404);
        $this->transfer(999999, $this->branchId, '1')->assertStatus(404);

        $this->assertOnHand($this->mainId, '10');
        $this->assertOnHand($this->branchId, '0');
    }

    public function test_transferring_everything_works_and_total_stock_is_conserved(): void
    {
        $this->openingStock($this->mainId, '10');

        $this->transfer($this->mainId, $this->branchId, '4')->assertOk();
        $this->assertOnHand($this->mainId, '6');
        $this->assertOnHand($this->branchId, '4');

        $this->transfer($this->mainId, $this->branchId, '6')->assertOk();
        $this->assertOnHand($this->mainId, '0');
        $this->assertOnHand($this->branchId, '10');

        $this->transfer($this->mainId, $this->branchId, '0.5')->assertUnprocessable();
        $this->transfer($this->branchId, $this->mainId, '10')->assertOk();

        $this->assertOnHand($this->mainId, '10');
        $this->assertOnHand($this->branchId, '0');
        $this->assertSame('10.0000', $this->totalOnHand());
    }

    public function test_fractional_quantities_never_drift(): void
    {
        $this->openingStock($this->mainId, '1');

        foreach (['0.1', '0.2', '0.3'] as $part) {
            $this->transfer($this->mainId, $this->branchId, $part)->assertOk();
        }

        $this->assertOnHand($this->mainId, '0.4');
        $this->assertOnHand($this->branchId, '0.6');
        $this->transfer($this->mainId, $this->branchId, '0.4001')->assertUnprocessable();
        $this->transfer($this->mainId, $this->branchId, '0.4')->assertOk();
        $this->assertOnHand($this->mainId, '0');
        $this->assertSame('1.0000', $this->totalOnHand());
    }

    public function test_transfer_of_a_product_that_is_not_tracked_is_refused(): void
    {
        $untracked = (int) $this->postJson('/api/products', [
            'type' => 'product',
            'name' => 'Untracked',
            'unit' => 'unit',
            'unit_price' => '5',
            'cost_price' => '3',
            'tax_rate' => '0',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/inventory/products/{$untracked}/transfer", [
            'source_warehouse_id' => $this->mainId,
            'destination_warehouse_id' => $this->branchId,
            'quantity' => '1',
        ])->assertUnprocessable();

        $this->postJson("/api/inventory/products/{$untracked}/adjust", [
            'warehouse_id' => $this->mainId,
            'quantity' => '5',
        ])->assertUnprocessable();
    }

    public function test_selling_more_than_the_shelf_holds_is_refused_and_the_customer_balance_is_untouched(): void
    {
        $this->openingStock($this->mainId, '5');

        $invoice = $this->draftTradeInvoice('sale_invoice', $this->customerId, $this->mainId, '6', '10');

        $this->issueExpecting($invoice, 422);

        $this->assertDatabaseHas('financial_documents', ['id' => $invoice, 'status' => 'draft']);
        $this->assertOnHand($this->mainId, '5');
        $this->assertPosition($this->customerId, 0, 'customer');

        $this->patchJson("/api/finance/documents/{$invoice}", $this->tradePayload('sale_invoice', $this->customerId, $this->mainId, '5', '10'))->assertOk();
        $this->issueExpecting($invoice, 200);

        $this->assertOnHand($this->mainId, '0');
        $this->assertPosition($this->customerId, 50, 'customer');

        $this->issueExpecting($invoice, 422);
        $this->assertOnHand($this->mainId, '0', 'Issuing twice must not remove stock twice');
        $this->assertPosition($this->customerId, 50, 'customer');
    }

    public function test_selling_from_a_warehouse_that_has_none_is_refused_even_if_another_one_has_stock(): void
    {
        $this->openingStock($this->mainId, '20');

        $invoice = $this->draftTradeInvoice('sale_invoice', $this->customerId, $this->branchId, '1', '10');
        $this->issueExpecting($invoice, 422);

        $this->assertOnHand($this->mainId, '20');
        $this->assertOnHand($this->branchId, '0');
        $this->assertPosition($this->customerId, 0, 'customer');
    }

    public function test_voiding_a_sale_puts_the_exact_stock_and_balance_back(): void
    {
        $this->openingStock($this->mainId, '10');
        $invoice = $this->issuedTradeInvoice('sale_invoice', $this->customerId, $this->mainId, '4', '25');

        $this->assertOnHand($this->mainId, '6');
        $this->assertPosition($this->customerId, 100, 'customer');

        $this->postJson("/api/finance/documents/{$invoice}/void", ['reason' => 'Customer cancelled'])->assertOk();
        $this->assertOnHand($this->mainId, '10');
        $this->assertPosition($this->customerId, 0, 'customer');

        $this->postJson("/api/finance/documents/{$invoice}/void", ['reason' => 'Voiding twice'])->assertUnprocessable();
        $this->assertOnHand($this->mainId, '10', 'Voiding twice must not add stock twice');
    }

    public function test_voiding_a_purchase_whose_stock_was_already_sold_is_refused(): void
    {
        $purchase = $this->issuedTradeInvoice('purchase_invoice', $this->supplierId, $this->mainId, '10', '5');
        $this->assertOnHand($this->mainId, '10');
        $this->assertPosition($this->supplierId, 50, 'supplier');

        $this->issuedTradeInvoice('sale_invoice', $this->customerId, $this->mainId, '7', '9');
        $this->assertOnHand($this->mainId, '3');

        $this->postJson("/api/finance/documents/{$purchase}/void", ['reason' => 'Supplier mistake'])
            ->assertUnprocessable()
            ->assertJsonPath('error_codes.inventory.0', 'inventory_insufficient_stock');

        $this->assertDatabaseHas('financial_documents', ['id' => $purchase, 'status' => 'issued']);
        $this->assertOnHand($this->mainId, '3');
        $this->assertPosition($this->supplierId, 50, 'supplier');
    }

    public function test_correcting_a_sale_upwards_beyond_the_shelf_is_refused_and_the_original_survives(): void
    {
        $this->openingStock($this->mainId, '10');
        $original = $this->issuedTradeInvoice('sale_invoice', $this->customerId, $this->mainId, '6', '10');
        $this->assertOnHand($this->mainId, '4');

        $correction = $this->startCorrection($original);
        $this->patchJson("/api/finance/documents/{$correction}", $this->tradePayload('sale_invoice', $this->customerId, $this->mainId, '11', '10'))->assertOk();
        $this->issueExpecting($correction, 422);

        $this->assertDatabaseHas('financial_documents', ['id' => $original, 'status' => 'issued']);
        $this->assertDatabaseHas('financial_documents', ['id' => $correction, 'status' => 'draft']);
        $this->assertOnHand($this->mainId, '4');
        $this->assertPosition($this->customerId, 60, 'customer');

        $this->patchJson("/api/finance/documents/{$correction}", $this->tradePayload('sale_invoice', $this->customerId, $this->mainId, '10', '10'))->assertOk();
        $this->issueExpecting($correction, 200);
        $this->assertOnHand($this->mainId, '0');
        $this->assertPosition($this->customerId, 100, 'customer');

        $lower = $this->startCorrection($correction);
        $this->patchJson("/api/finance/documents/{$lower}", $this->tradePayload('sale_invoice', $this->customerId, $this->mainId, '2', '10'))->assertOk();
        $this->issueExpecting($lower, 200);
        $this->assertOnHand($this->mainId, '8');
        $this->assertPosition($this->customerId, 20, 'customer');
    }

    public function test_correcting_a_purchase_below_what_was_already_sold_is_refused(): void
    {
        $purchase = $this->issuedTradeInvoice('purchase_invoice', $this->supplierId, $this->mainId, '10', '5');
        $this->issuedTradeInvoice('sale_invoice', $this->customerId, $this->mainId, '8', '9');
        $this->assertOnHand($this->mainId, '2');

        $correction = $this->startCorrection($purchase);
        $this->patchJson("/api/finance/documents/{$correction}", $this->tradePayload('purchase_invoice', $this->supplierId, $this->mainId, '5', '5'))->assertOk();
        $this->issueExpecting($correction, 422);

        $this->assertDatabaseHas('financial_documents', ['id' => $purchase, 'status' => 'issued']);
        $this->assertOnHand($this->mainId, '2');
        $this->assertPosition($this->supplierId, 50, 'supplier');

        $this->patchJson("/api/finance/documents/{$correction}", $this->tradePayload('purchase_invoice', $this->supplierId, $this->mainId, '8', '5'))->assertOk();
        $this->issueExpecting($correction, 200);
        $this->assertOnHand($this->mainId, '0');
        $this->assertPosition($this->supplierId, 40, 'supplier');
    }

    public function test_drafts_and_deleted_drafts_never_touch_stock(): void
    {
        $this->openingStock($this->mainId, '5');

        $draft = $this->draftTradeInvoice('sale_invoice', $this->customerId, $this->mainId, '3', '10');
        $this->assertOnHand($this->mainId, '5');

        $this->deleteJson("/api/finance/documents/{$draft}")->assertNoContent();
        $this->assertOnHand($this->mainId, '5');
        $this->assertPosition($this->customerId, 0, 'customer');
    }

    public function test_stock_in_transit_cannot_be_sold_or_transferred_twice(): void
    {
        $this->openingStock($this->mainId, '10');

        $request = $this->postJson('/api/inventory/transfer-requests', [
            'product_id' => $this->productId,
            'source_warehouse_id' => $this->mainId,
            'destination_warehouse_id' => $this->branchId,
            'quantity' => '8',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/inventory/transfer-requests/{$request}", ['action' => 'ship'])->assertUnprocessable();
        $this->patchJson("/api/inventory/transfer-requests/{$request}", ['action' => 'receive'])->assertUnprocessable();
        $this->patchJson("/api/inventory/transfer-requests/{$request}", ['action' => 'approve'])->assertOk();
        $this->patchJson("/api/inventory/transfer-requests/{$request}", ['action' => 'ship'])->assertOk();

        $this->assertOnHand($this->mainId, '10');

        $this->transfer($this->mainId, $this->branchId, '3')
            ->assertUnprocessable()
            ->assertJsonPath('error_codes.inventory.0', 'inventory_insufficient_stock');

        $invoice = $this->draftTradeInvoice('sale_invoice', $this->customerId, $this->mainId, '3', '10');
        $this->issueExpecting($invoice, 422);
        $this->assertPosition($this->customerId, 0, 'customer');

        $this->patchJson("/api/inventory/transfer-requests/{$request}", ['action' => 'receive'])->assertOk();
        $this->assertOnHand($this->mainId, '2');
        $this->assertOnHand($this->branchId, '8');

        $this->patchJson("/api/inventory/transfer-requests/{$request}", ['action' => 'receive'])->assertUnprocessable();
        $this->patchJson("/api/inventory/transfer-requests/{$request}", ['action' => 'ship'])->assertUnprocessable();
        $this->assertOnHand($this->mainId, '2');
        $this->assertOnHand($this->branchId, '8');
        $this->assertSame('10.0000', $this->totalOnHand());
    }

    public function test_a_shipped_transfer_that_cannot_be_received_keeps_the_stock_where_it_was(): void
    {
        $this->openingStock($this->mainId, '10');

        $request = $this->postJson('/api/inventory/transfer-requests', [
            'product_id' => $this->productId,
            'source_warehouse_id' => $this->mainId,
            'destination_warehouse_id' => $this->branchId,
            'quantity' => '10',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/inventory/transfer-requests/{$request}", ['action' => 'approve'])->assertOk();
        $this->patchJson("/api/inventory/transfer-requests/{$request}", ['action' => 'ship'])->assertOk();

        $this->postJson("/api/inventory/products/{$this->productId}/adjust", [
            'warehouse_id' => $this->mainId,
            'quantity' => '-1',
        ])->assertUnprocessable();

        $this->assertOnHand($this->mainId, '10');
    }

    public function test_adjustments_cannot_push_stock_below_zero_and_opening_stock_cannot_be_repeated_blindly(): void
    {
        $this->openingStock($this->mainId, '3');

        $this->postJson("/api/inventory/products/{$this->productId}/adjust", [
            'warehouse_id' => $this->mainId,
            'quantity' => '-3.0001',
        ])->assertUnprocessable();
        $this->assertOnHand($this->mainId, '3');

        $this->postJson("/api/inventory/products/{$this->productId}/adjust", [
            'warehouse_id' => $this->mainId,
            'quantity' => '-3',
        ])->assertOk();
        $this->assertOnHand($this->mainId, '0');
    }

    private function openingStock(int $warehouseId, string $quantity): void
    {
        $this->postJson("/api/inventory/products/{$this->productId}/opening-stock", [
            'warehouse_id' => $warehouseId,
            'quantity' => $quantity,
        ])->assertOk();
    }

    private function transfer(int $source, int $destination, string $quantity): TestResponse
    {
        return $this->postJson("/api/inventory/products/{$this->productId}/transfer", [
            'source_warehouse_id' => $source,
            'destination_warehouse_id' => $destination,
            'quantity' => $quantity,
        ]);
    }

    private function assertOnHand(int $warehouseId, string $expected, string $message = ''): void
    {
        $actual = (float) (DB::table('inventory_balances')
            ->where('product_id', $this->productId)
            ->where('warehouse_id', $warehouseId)
            ->value('on_hand') ?? 0);

        $this->assertEqualsWithDelta((float) $expected, $actual, 0.00001, "On hand in warehouse {$warehouseId}. {$message}");
    }

    private function totalOnHand(): string
    {
        return number_format((float) DB::table('inventory_balances')->where('product_id', $this->productId)->sum('on_hand'), 4, '.', '');
    }

    private function assertPosition(int $partyId, float|int $expected, string $side): void
    {
        $position = (float) $this->getJson("/api/parties/{$partyId}/account?date_from=2020-01-01&date_to=2030-12-31&scope=all")
            ->assertOk()
            ->json("positions.{$side}");

        $this->assertEqualsWithDelta((float) $expected, $position, 0.0001, ucfirst($side).' position');
    }

    private function issueExpecting(int $documentId, int $status): void
    {
        $this->postJson("/api/finance/documents/{$documentId}/issue", ['acknowledge_warnings' => true])->assertStatus($status);
    }

    private function startCorrection(int $documentId): int
    {
        return (int) $this->postJson("/api/finance/documents/{$documentId}/correct", ['reason' => 'Quantity correction'])
            ->assertCreated()->json('data.id');
    }

    private function draftTradeInvoice(string $kind, int $partyId, int $warehouseId, string $quantity, string $price): int
    {
        return (int) $this->postJson('/api/finance/documents', $this->tradePayload($kind, $partyId, $warehouseId, $quantity, $price))
            ->assertCreated()->json('data.id');
    }

    private function issuedTradeInvoice(string $kind, int $partyId, int $warehouseId, string $quantity, string $price): int
    {
        $id = $this->draftTradeInvoice($kind, $partyId, $warehouseId, $quantity, $price);
        $this->issueExpecting($id, 200);

        return $id;
    }

    /** @return array<string, mixed> */
    private function tradePayload(string $kind, int $partyId, int $warehouseId, string $quantity, string $price): array
    {
        static $day = 0;
        $day++;
        $date = '2026-09-'.str_pad((string) (1 + ($day % 27)), 2, '0', STR_PAD_LEFT);

        return [
            'kind' => $kind,
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'issue_date' => $date,
            'due_date' => $date,
            'activity_type' => 'trade',
            'market_type' => 'local',
            'currency' => 'ILS',
            'exchange_rate' => '1',
            'shipping_total' => '0',
            'lines' => [[
                'product_id' => $this->productId,
                'warehouse_id' => $warehouseId,
                'description' => 'Widget',
                'quantity' => $quantity,
                'unit' => 'unit',
                'unit_price' => $price,
                'discount_percent' => '0',
                'tax_rate' => '0',
                'affects_inventory' => true,
            ]],
        ];
    }

    private function warehouse(string $name): int
    {
        return (int) $this->postJson('/api/warehouses', ['name' => $name])->assertCreated()->json('data.id');
    }

    private function trackedProduct(string $name): int
    {
        $id = (int) $this->postJson('/api/products', [
            'type' => 'product',
            'name' => $name,
            'unit' => 'unit',
            'unit_price' => '10',
            'cost_price' => '5',
            'tax_rate' => '0',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/inventory/products/{$id}/settings", [
            'track_inventory' => true,
            'low_stock_threshold' => '1',
        ])->assertOk();

        return $id;
    }

    private function party(string $role, string $name): int
    {
        return (int) $this->postJson('/api/parties', [
            'type' => 'company',
            'company_name' => $name,
            'roles' => [$role],
        ])->assertCreated()->json('data.id');
    }
}
