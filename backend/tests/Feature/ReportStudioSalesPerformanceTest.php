<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Workspace\WorkspacePermissions;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReportStudioSalesPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_performance_counts_equal_invoice_values_once_each_and_keeps_currencies_separate(): void
    {
        $owner = User::factory()->create();
        $other = Organization::create(['name' => 'Foreign studio']);
        $other->users()->attach($owner->id, ['role' => 'owner']);
        app(TenantContext::class)->set($other, OrganizationRole::Owner);
        $this->invoice($owner->id, 'FOREIGN', 10000, 'ILS');

        $organization = Organization::create(['name' => 'Synthetic studio sales']);
        $organization->forceFill(['preferences' => ['currency' => 'ILS']])->save();
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $this->invoice($owner->id, 'S-1', 100, 'ILS');
        $this->invoice($owner->id, 'S-2', 100, 'ILS', date: '2026-05-31');
        $this->invoice($owner->id, 'USD-1', 900, 'USD');
        $this->invoice($owner->id, 'S-DRAFT', 500, 'ILS', 'draft');
        $this->invoice($owner->id, 'S-OUTSIDE', 500, 'ILS', date: '2026-06-01');
        $this->invoice(null, 'UNKNOWN-COST', 10, 'ILS', cost: 0);

        $period = ['feature' => 'sales-performance', 'date_from' => '2026-05-01', 'date_to' => '2026-05-31'];
        $api = '/api/report-studio';
        $this->postJson($api.'/targets', [
            'dimension_type' => 'employee', 'dimension_id' => $owner->id, 'metric' => 'sales',
            'period_start' => '2026-05-01', 'period_end' => '2026-05-31', 'target_value' => 400, 'currency' => 'ILS',
        ])->assertOk();

        $result = $this->postJson($api.'/run', $period + ['currency' => 'ILS'])
            ->assertOk()->assertJsonPath('data.meta.currency', 'ILS')
            ->assertJsonPath('data.available_currencies', ['ILS', 'USD'])->json('data');
        $rows = collect($result['rows'])->keyBy('employee_id');
        $this->assertEquals(2, $rows[$owner->id]['deals']);
        $this->assertEquals(200, $rows[$owner->id]['sales']);
        $this->assertEquals(120, $rows[$owner->id]['gross_profit']);
        $this->assertEquals(100, $rows[$owner->id]['average_deal']);
        $this->assertEquals(40, $rows[$owner->id]['collections']);
        $this->assertEquals(50, $rows[$owner->id]['target_achievement_percent']);
        $this->assertNull($rows[0]['gross_profit']);
        $this->assertEquals(1, $rows[0]['invoices_missing_cost']);

        $usd = $this->postJson($api.'/run', $period + ['currency' => 'USD'])->assertOk()->json('data.rows.0');
        $this->assertEquals(900, $usd['sales']);
        $this->assertNull($usd['target']);
        $this->assertNull($usd['gross_profit']);

        $drill = $this->postJson($api.'/drill-down', $period + [
            'currency' => 'ILS', 'employee_id' => $owner->id,
            'dimension' => 'employee', 'dimension_value' => $owner->name,
        ])->assertOk()->assertJsonCount(2, 'data.invoices')->json('data');
        $this->assertEquals(200, $drill['months'][0]['total']);
        $this->assertEqualsCanonicalizing(['S-1', 'S-2'], array_column($drill['invoices'], 'number'));

        $this->postJson($api.'/snapshots', [
            'name' => 'Restricted sales snapshot', 'as_of_date' => '2026-05-31',
            'definition' => $period, 'payload' => $result,
        ])->assertCreated();

        $restricted = User::factory()->create();
        $organization->users()->attach($restricted->id, ['role' => 'employee']);
        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'Reports without sales', 'base_role' => 'employee',
            'is_custom' => true, 'permissions' => json_encode(['reports.view', 'reports.studio.view', 'reports.studio.run', 'reports.studio.drill_down'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('memberships')->where('organization_id', $organization->id)->where('user_id', $restricted->id)
            ->update(['workspace_role_id' => $role]);
        WorkspacePermissions::flushCustomCache();
        $this->actingAs($restricted)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::Employee);
        $this->postJson($api.'/run', $period)->assertForbidden();
        $this->postJson($api.'/drill-down', $period)->assertForbidden();
        $this->getJson($api)->assertOk()->assertJsonCount(0, 'snapshots')->assertJsonCount(0, 'targets');
    }

    public function test_profitability_and_scenario_do_not_turn_missing_snapshot_cost_into_zero(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Profit evidence']);
        $organization->forceFill(['preferences' => ['currency' => 'ILS']])->save();
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $this->invoice($owner->id, 'P-1', 100, 'ILS');
        $this->invoice($owner->id, 'P-2', 100, 'ILS', date: '2026-05-31', cost: 0);
        $this->invoice($owner->id, 'P-DRAFT', 1000, 'ILS', 'draft');
        $period = ['date_from' => '2026-05-01', 'date_to' => '2026-05-31'];
        $api = '/api/report-studio/run';

        $data = $this->postJson($api, $period + ['feature' => 'customer-profitability'])
            ->assertOk()->assertJsonPath('data.meta.profit_schema', 1)->json('data.rows.0');
        $this->assertEquals(200, $data['net_revenue']);
        $this->assertEquals(2, $data['missing_costs']);
        $this->assertNull($data['cost']);
        $this->assertNull($data['gross_profit']);
        $this->assertNull($data['quantity']);

        $scenario = $this->postJson($api, $period + ['feature' => 'scenario-reports'])
            ->assertOk()->json('data.rows');
        $this->assertNull($scenario[0]['profit']);
        $this->assertNull($scenario[1]['profit']);
        $this->postJson($api, $period + ['feature' => 'top-bottom', 'metric' => 'gross_profit'])
            ->assertOk()->assertJsonCount(0, 'data.rows');
    }

    public function test_tax_and_returns_use_posted_documents_in_one_currency_and_never_use_original_invoice_as_refund(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Tax and return evidence']);
        $organization->forceFill(['preferences' => ['currency' => 'ILS']])->save();
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $invoice = FinancialDocument::create([
            'kind' => 'sale_invoice', 'number' => 'TAX-SALE', 'status' => 'issued', 'issue_date' => '2026-05-31',
            'currency' => 'ILS', 'total' => 100, 'tax_total' => 10, 'balance_due' => 100, 'created_by' => $owner->id,
        ]);
        foreach ([
            ['sale_credit_note', 'TAX-CREDIT', 'issued', 'ILS', 20, 2],
            ['purchase_invoice', 'TAX-PURCHASE', 'issued', 'ILS', 50, 5],
            ['purchase_credit_note', 'TAX-P-CREDIT', 'issued', 'ILS', 10, 1],
            ['sale_invoice', 'TAX-USD', 'issued', 'USD', 500, 50],
            ['sale_invoice', 'TAX-DRAFT', 'draft', 'ILS', 1000, 100],
            ['sale_invoice', 'TAX-ZERO', 'issued', 'ILS', 10, 0],
        ] as [$kind, $number, $status, $currency, $total, $tax]) {
            FinancialDocument::create([
                'kind' => $kind, 'number' => $number, 'status' => $status, 'issue_date' => '2026-05-31',
                'currency' => $currency, 'total' => $total, 'tax_total' => $tax, 'balance_due' => $total,
                'created_by' => $owner->id,
            ]);
        }
        DB::table('return_requests')->insert([
            'organization_id' => $organization->id, 'financial_document_id' => $invoice->id,
            'kind' => 'sale_return', 'status' => 'requested', 'reason' => 'Synthetic request',
            'total_quantity' => 1, 'created_at' => '2026-05-31 23:00:00', 'updated_at' => '2026-05-31 23:00:00',
        ]);

        $period = ['date_from' => '2026-05-01', 'date_to' => '2026-05-31', 'currency' => 'ILS'];
        $api = '/api/report-studio/run';
        $tax = $this->postJson($api, $period + ['feature' => 'tax-center'])
            ->assertOk()->assertJsonPath('data.meta.currency', 'ILS')
            ->assertJsonPath('data.available_currencies', ['ILS', 'USD'])->json('data.rows.0');
        $this->assertEquals(8, $tax['sales_tax']);
        $this->assertEquals(4, $tax['purchase_tax']);
        $this->assertEquals(4, $tax['net_tax_position']);
        $this->assertEquals(10, $tax['zero_tax_sales']);

        $returns = $this->postJson($api, $period + ['feature' => 'returns-analysis'])
            ->assertOk()->assertJsonCount(3, 'data.rows')->json('data');
        $records = collect($returns['rows'])->keyBy('kind');
        $this->assertEquals(20, $records['sale_credit_note']['amount']);
        $this->assertEquals(10, $records['purchase_credit_note']['amount']);
        $this->assertNull($records['sale_return_request']['amount']);
        $this->assertEquals(1, $records['sale_return_request']['count']);
        $this->assertEquals(110, $returns['meta']['sales_invoice_total']);
        $this->assertEquals(20, $returns['meta']['sales_credit_note_total']);
        $this->postJson($api, ['currency' => 'USD'] + $period + ['feature' => 'tax-center'])
            ->assertOk()->assertJsonPath('data.meta.currency', 'USD')->assertJsonPath('data.rows.0.sales_tax', 50);
    }

    public function test_stock_report_retains_idle_stock_and_reconciles_signed_movements_by_product(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Movement evidence']);
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $warehouse = Warehouse::create(['name' => 'Synthetic stock', 'code' => 'SYN']);
        $active = Product::factory()->create(['name' => 'Active item', 'type' => 'product', 'track_inventory' => true]);
        $idle = Product::factory()->create(['name' => 'Idle item', 'type' => 'product', 'track_inventory' => true]);
        foreach ([
            [$active->id, 'opening', 100, 100, '2026-04-20'],
            [$idle->id, 'opening', 50, 50, '2026-04-20'],
            [$active->id, 'production_in', 10, 110, '2026-05-05'],
            [$active->id, 'production_reversal_out', -10, 100, '2026-05-06'],
            [$active->id, 'production_out', -5, 95, '2026-05-07'],
            [$active->id, 'production_reversal_in', 5, 100, '2026-05-08'],
            [$active->id, 'sale', -20, 80, '2026-05-31'],
            [$active->id, 'purchase', 100, 180, '2026-06-01'],
        ] as [$product, $type, $quantity, $balance, $date]) {
            DB::table('stock_movements')->insert([
                'organization_id' => $organization->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product,
                'type' => $type, 'quantity' => $quantity, 'balance_after' => $balance,
                'created_at' => $date.' 12:00:00', 'updated_at' => $date.' 12:00:00',
            ]);
        }
        $period = ['date_from' => '2026-05-01', 'date_to' => '2026-05-31'];
        $api = '/api/report-studio/run';
        $movement = $this->postJson($api, $period + ['feature' => 'inventory-movement'])
            ->assertOk()->assertJsonCount(2, 'data.rows')->json('data.rows');
        $byProduct = collect($movement)->keyBy('product');
        $this->assertEquals(100, $byProduct['Active item']['opening_stock']);
        $this->assertEquals(80, $byProduct['Active item']['closing_stock']);
        $this->assertEquals(20, $byProduct['Active item']['sold']);
        $this->assertEquals(0, $byProduct['Active item']['produced']);
        $this->assertEquals(0, $byProduct['Active item']['consumed']);
        $this->assertEquals(0, $byProduct['Active item']['balance_difference']);
        $this->assertEquals(50, $byProduct['Idle item']['closing_stock']);

        $turnover = $this->postJson($api, $period + ['feature' => 'inventory-turnover'])
            ->assertOk()->assertJsonCount(2, 'data.rows')->json('data.rows');
        $turnoverByProduct = collect($turnover)->keyBy('product');
        $this->assertEqualsWithDelta(20 / 90, $turnoverByProduct['Active item']['unit_turnover'], 0.00001);
        $this->assertEqualsWithDelta(31 / (20 / 90), $turnoverByProduct['Active item']['days_on_hand'], 0.00001);
        $this->assertNull($turnoverByProduct['Idle item']['days_on_hand']);
    }

    private function invoice(?int $employee, string $number, int $total, string $currency, string $status = 'issued', string $date = '2026-05-10', int $cost = 20): void
    {
        $doc = FinancialDocument::create([
            'kind' => 'sale_invoice', 'number' => $number, 'status' => $status, 'issue_date' => $date,
            'currency' => $currency, 'total' => $total, 'paid_total' => min(20, $total), 'balance_due' => max(0, $total - 20),
            'credit_total' => 0, 'created_by' => $employee,
        ]);
        foreach ([1, 2] as $position) {
            FinancialDocumentLine::create([
                'financial_document_id' => $doc->id, 'position' => $position, 'description' => 'Synthetic test line',
                'quantity' => 1, 'unit_price' => $total / 2, 'line_subtotal' => $total / 2,
                'line_discount' => 0, 'cost_price_snapshot' => $cost,
            ]);
        }
    }
}
