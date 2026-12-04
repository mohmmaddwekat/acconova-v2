<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\PartyAdjustment;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The income statement and the balance sheet read the same ledger as the trial balance, so every figure has to
 * agree with it and with the documents behind it.
 */
class LedgerStatementsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private int $customer;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organization = Organization::create(['name' => 'Statements workspace']);
        $this->organization->users()->attach($this->user->id, ['role' => 'owner']);

        $this->actingAs($this->user)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);

        $this->customer = (int) $this->postJson('/api/parties', [
            'type' => 'company',
            'company_name' => 'Statements customer',
            'roles' => ['customer'],
        ])->assertCreated()->json('data.id');
    }

    public function test_sales_discounts_and_expenses_reach_the_income_statement_with_their_documents(): void
    {
        $this->issuedInvoice('2026-09-20', '1000');
        $this->cashMovement('outgoing', 'rent', '300', '2026-09-22');
        $this->cashMovement('outgoing', 'utilities', '120', '2026-09-23');
        $this->cashMovement('incoming', 'other_income', '40', '2026-09-24');

        $this->useTenant();
        PartyAdjustment::factory()->create(['party_id' => $this->customer, 'side' => 'customer', 'direction' => 'we_owe', 'amount' => 50, 'adjustment_date' => '2026-09-25', 'created_by' => $this->user->id]);

        $statement = $this->getJson('/api/reports/ledger/income-statement?from=2026-09-01&to=2026-09-30')->assertOk()->json('data');

        $this->assertEqualsWithDelta(1000, $statement['revenue'], 0.0001);
        $this->assertEqualsWithDelta(50, $statement['sales_discounts'], 0.0001);
        $this->assertEqualsWithDelta(420, $statement['expenses_total'], 0.0001);
        $this->assertSame('rent', $statement['expenses'][0]['category']);
        $this->assertEqualsWithDelta(40, $statement['other_income_total'], 0.0001);
        $this->assertEqualsWithDelta(1000 - 50 - 420 + 40, $statement['net_profit'], 0.0001);

        $rent = $this->getJson('/api/reports/ledger/entries?account=5100&category=rent&from=2026-09-01&to=2026-09-30')->assertOk()->json('data');
        $this->assertCount(1, $rent);
        $this->assertEqualsWithDelta(300, $rent[0]['debit'], 0.0001);
    }

    public function test_the_balance_sheet_balances_and_includes_account_opening_balances(): void
    {
        $this->putJson('/api/reports/ledger/account-opening', [
            'date' => '2026-01-01',
            'balances' => ['1000' => 5000, '1200' => 2000, '2200' => 1500],
        ])->assertOk()->assertJsonPath('data.balances.1000', 5000);

        $this->issuedInvoice('2026-09-20', '1000');
        $this->cashMovement('outgoing', 'rent', '300', '2026-09-22');

        $sheet = $this->getJson('/api/reports/ledger/balance-sheet?to=2026-12-31')->assertOk()->json('data');

        $this->assertTrue($sheet['balanced']);
        $this->assertEqualsWithDelta(1000, collect($sheet['assets'])->firstWhere('code', '1100')['amount'], 0.0001);
        $this->assertEqualsWithDelta(4700, collect($sheet['assets'])->firstWhere('code', '1000')['amount'], 0.0001);
        $this->assertEqualsWithDelta(1500, collect($sheet['liabilities'])->firstWhere('code', '2200')['amount'], 0.0001);
        $this->assertEqualsWithDelta(5500, collect($sheet['equity'])->firstWhere('code', '3000')['amount'], 0.0001);
        $this->assertEqualsWithDelta(700, collect($sheet['equity'])->firstWhere('code', 'earnings')['amount'], 0.0001);

        $this->putJson('/api/reports/ledger/account-opening', ['date' => '2026-01-01', 'balances' => ['1000' => 0]])->assertOk();
        $after = $this->getJson('/api/reports/ledger/balance-sheet?to=2026-12-31')->assertOk()->json('data');
        $this->assertTrue($after['balanced']);
        $this->assertNull(collect($after['assets'])->firstWhere('code', '1200'), 'An account left at zero is cleared');
    }

    public function test_the_cost_of_goods_sold_comes_out_of_stock_and_is_reversed_with_the_invoice(): void
    {
        $warehouse = (int) $this->postJson('/api/warehouses', ['name' => 'Ledger warehouse'])->assertCreated()->json('data.id');
        $product = (int) $this->postJson('/api/products', [
            'type' => 'product', 'name' => 'Costed product', 'sku' => null, 'unit' => 'unit',
            'unit_price' => '100.0000', 'cost_price' => '50.0000', 'tax_rate' => '0',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/inventory/products/{$product}/settings", ['track_inventory' => true, 'low_stock_threshold' => '1'])->assertOk();
        $this->postJson("/api/inventory/products/{$product}/opening-stock", ['warehouse_id' => $warehouse, 'quantity' => '10'])->assertOk();
        $this->putJson('/api/reports/ledger/account-opening', ['date' => '2026-01-01', 'balances' => ['1200' => 500]])->assertOk();

        $sale = (int) $this->postJson('/api/finance/documents', [
            'kind' => 'sale_invoice', 'party_id' => $this->customer, 'issue_date' => '2026-09-20', 'currency' => 'ILS',
            'lines' => [[
                'product_id' => $product, 'warehouse_id' => $warehouse, 'description' => 'Costed', 'quantity' => '3', 'unit' => 'unit',
                'unit_price' => '100', 'discount_percent' => '0', 'tax_rate' => '0', 'affects_inventory' => true,
            ]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/finance/documents/{$sale}/issue", ['acknowledge_warnings' => true])->assertOk();

        $statement = $this->getJson('/api/reports/ledger/income-statement?from=2026-09-01&to=2026-09-30')->assertOk()->json('data');
        $this->assertEqualsWithDelta(300, $statement['revenue'], 0.0001);
        $this->assertEqualsWithDelta(150, $statement['cost_of_goods'], 0.0001);
        $this->assertEqualsWithDelta(150, $statement['gross_profit'], 0.0001);

        $sheet = $this->getJson('/api/reports/ledger/balance-sheet?to=2026-12-31')->assertOk()->json('data');
        $this->assertTrue($sheet['balanced']);
        $this->assertEqualsWithDelta(350, collect($sheet['assets'])->firstWhere('code', '1200')['amount'], 0.0001);

        $this->postJson("/api/finance/documents/{$sale}/void", ['reason' => 'Cancelled'])->assertOk();

        $voided = $this->getJson('/api/reports/ledger/income-statement?from=2026-09-01&to=2026-09-30')->assertOk()->json('data');
        $this->assertEqualsWithDelta(0, $voided['cost_of_goods'], 0.0001);
        $this->assertEqualsWithDelta(0, $voided['revenue'], 0.0001);
    }

    public function test_only_an_owner_or_admin_can_enter_account_opening_balances(): void
    {
        $manager = User::factory()->create();
        $this->organization->users()->attach($manager->id, ['role' => 'manager']);
        $this->actingAs($manager)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);

        $this->putJson('/api/reports/ledger/account-opening', ['date' => '2026-01-01', 'balances' => ['1000' => 10]])->assertForbidden();
    }

    private function useTenant(): void
    {
        app(TenantContext::class)->set($this->organization, OrganizationRole::Owner);
    }

    private function cashMovement(string $direction, string $category, string $amount, string $date): void
    {
        $id = (int) $this->postJson('/api/finance/cash-movements', [
            'direction' => $direction,
            'category' => $category,
            'amount' => $amount,
            'currency' => 'ILS',
            'movement_date' => $date,
            'method' => 'cash',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/finance/cash-movements/{$id}/post", ['acknowledge_duplicate' => true])->assertOk();
    }

    private function issuedInvoice(string $date, string $price): int
    {
        $id = (int) $this->postJson('/api/finance/documents', [
            'kind' => 'sale_invoice',
            'party_id' => $this->customer,
            'issue_date' => $date,
            'due_date' => $date,
            'activity_type' => 'services',
            'market_type' => 'local',
            'currency' => 'ILS',
            'exchange_rate' => '1',
            'shipping_total' => '0',
            'lines' => [[
                'description' => 'Service',
                'quantity' => '1',
                'unit' => 'service',
                'unit_price' => $price,
                'discount_percent' => '0',
                'tax_rate' => '0',
                'affects_inventory' => false,
            ]],
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/finance/documents/{$id}/issue", ['acknowledge_warnings' => true])->assertOk();

        return $id;
    }
}
