<?php

namespace Tests\Feature;

use App\Models\InventoryBalance;
use App\Models\Organization;
use App\Models\StockMovement;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StocktakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_sheet_and_draft_calculate_differences_and_values(): void
    {
        [$productId, $warehouseId] = $this->stockedProduct('10');

        $this->putJson('/api/reports/stocktake', $this->payload($warehouseId, $productId, '7'))->assertOk()
            ->assertJsonPath('data.lines.0.system_quantity', 10)
            ->assertJsonPath('data.lines.0.counted_quantity', 7)
            ->assertJsonPath('data.lines.0.difference', -3)
            ->assertJsonPath('data.lines.0.difference_value', -30)
            ->assertJsonPath('data.totals.system_value', 100)
            ->assertJsonPath('data.totals.counted_value', 70)
            ->assertJsonPath('data.totals.difference_value', -30);

        $this->getJson("/api/reports/stocktake?warehouse_id={$warehouseId}")->assertOk()
            ->assertJsonPath('data.lines.0.counted_quantity', 7);

        $this->assertSame('10.0000', InventoryBalance::query()->withoutGlobalScopes()->value('on_hand'));
    }

    public function test_approval_creates_the_adjustment_once_and_blocks_a_second_approval(): void
    {
        [$productId, $warehouseId] = $this->stockedProduct('10');
        $stocktakeId = (int) $this->putJson('/api/reports/stocktake', $this->payload($warehouseId, $productId, '7'))->json('data.stocktake.id');

        $this->postJson("/api/reports/stocktakes/{$stocktakeId}/approve")->assertOk()
            ->assertJsonPath('data.stocktake.status', 'approved')
            ->assertJsonPath('data.totals.difference_value', -30);

        $this->assertDatabaseHas('stocktakes', ['id' => $stocktakeId, 'complete_count' => true]);
        $this->assertSame('7.0000', InventoryBalance::query()->withoutGlobalScopes()->value('on_hand'));
        $this->assertSame(1, StockMovement::query()->withoutGlobalScopes()->where('type', 'adjustment')->count());

        $this->postJson("/api/reports/stocktakes/{$stocktakeId}/approve")->assertUnprocessable();

        $this->assertDatabaseHas('stocktakes', ['id' => $stocktakeId, 'complete_count' => true]);
        $this->assertSame('7.0000', InventoryBalance::query()->withoutGlobalScopes()->value('on_hand'));
        $this->assertSame(1, StockMovement::query()->withoutGlobalScopes()->where('type', 'adjustment')->count());
        $this->getJson('/api/reports/stocktakes')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_archived_products_are_left_out_of_the_sheet(): void
    {
        [$productId] = $this->stockedProduct('10');

        $this->getJson('/api/reports/stocktake')->assertOk()->assertJsonCount(1, 'data.lines');

        DB::table('products')->where('id', $productId)->update(['deleted_at' => now()]);

        $this->getJson('/api/reports/stocktake')->assertOk()->assertJsonCount(0, 'data.lines');
    }

    public function test_position_reports_stock_value_and_balance_sheet_groups(): void
    {
        $this->stockedProduct('10');

        $this->getJson('/api/reports/stocktake/position')->assertOk()
            ->assertJsonPath('data.stock_value', 100)
            ->assertJsonPath('data.stock_source', 'inventory')
            ->assertJsonStructure(['data' => ['cash', 'customers' => ['total', 'top'], 'suppliers' => ['total', 'top'], 'assets', 'liabilities', 'equity']]);
    }

    public function test_historical_position_uses_the_ledger_instead_of_current_stock(): void
    {
        $this->stockedProduct('10');
        $date = today()->subDay()->toDateString();

        $this->getJson('/api/reports/stocktake/position?to='.$date)->assertOk()
            ->assertJsonPath('data.as_of', $date)
            ->assertJsonPath('data.stock_source', 'ledger')
            ->assertJsonPath('data.stock_value', 0)
            ->assertJsonPath('data.current_balances_date', today()->toDateString());
    }

    public function test_closed_month_cannot_receive_a_backdated_stock_adjustment(): void
    {
        [$product, $warehouse] = $this->stockedProduct('10');
        $day = today()->subMonthNoOverflow()->startOfMonth();
        $payload = [...$this->payload($warehouse, $product, '7'), 'count_date' => $day->toDateString()];
        $id = $this->putJson('/api/reports/stocktake', $payload)->assertOk()->json('data.stocktake.id');
        $this->postJson('/api/accounting-periods/'.$day->format('Y-m').'/close')->assertOk();
        $this->postJson('/api/reports/stocktakes/'.$id.'/approve')->assertUnprocessable();
        $this->assertDatabaseHas('inventory_balances', ['product_id' => $product, 'on_hand' => 10]);
    }

    public function test_a_future_count_date_is_rejected(): void
    {
        [$productId, $warehouseId] = $this->stockedProduct('10');
        $payload = $this->payload($warehouseId, $productId, '7');
        $payload['count_date'] = now()->addDays(3)->toDateString();

        $this->putJson('/api/reports/stocktake', $payload)->assertUnprocessable();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $warehouseId, int $productId, string $counted): array
    {
        return [
            'warehouse_id' => $warehouseId,
            'count_date' => now()->toDateString(),
            'counts' => [['product_id' => $productId, 'warehouse_id' => $warehouseId, 'counted' => $counted]],
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function stockedProduct(string $quantity): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Stocktake Co']);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        $productId = (int) $this->postJson('/api/products', [
            'type' => 'product', 'name' => 'Counted Item', 'sku' => null, 'description' => null,
            'unit' => 'unit', 'unit_price' => '20.0000', 'cost_price' => '10.0000', 'tax_rate' => '0',
        ])->assertCreated()->json('data.id');
        $warehouseId = (int) $this->postJson('/api/warehouses', ['name' => 'Main'])->assertCreated()->json('data.id');

        $this->patchJson("/api/inventory/products/{$productId}/settings", ['track_inventory' => true, 'low_stock_threshold' => '1'])->assertOk();
        $this->postJson("/api/inventory/products/{$productId}/opening-stock", ['warehouse_id' => $warehouseId, 'quantity' => $quantity])->assertOk();

        return [$productId, $warehouseId];
    }
}
