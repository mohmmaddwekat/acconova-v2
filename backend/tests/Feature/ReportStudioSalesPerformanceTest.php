<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Organization;
use App\Models\User;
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
