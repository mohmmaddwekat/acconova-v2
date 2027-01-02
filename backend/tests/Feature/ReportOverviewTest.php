<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Enums\ProductType;
use App\Models\FinancePartnerEntry;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductionCostPeriod;
use App\Models\ProductionRecipe;
use App\Models\ProductionRecipeComponent;
use App\Models\ProductionRecipeOption;
use App\Models\Stocktake;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\LedgerPostingService;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_income_statement_counts_materials_once_and_keeps_wages_and_bills_apart(): void
    {
        $organization = $this->signIn();
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 6, 'tax_rate' => 0]);

        ProductionCostPeriod::create([
            'product_id' => $product->id, 'period' => '2026-05-01', 'quantity_produced' => '100',
            'material_unit_cost' => '4', 'overhead_unit_cost' => '2', 'unit_cost' => '6', 'wages_pool' => '0', 'expenses_pool' => '0',
        ]);

        $this->sale($product, 'S-1', 'issued', '2026-05-10', 1000, 100, 6);
        $this->sale($product, 'S-2', 'superseded', '2026-05-11', 500, 50, 6);

        DB::table('cash_movements')->insert([
            ['organization_id' => $organization->id, 'number' => 'CP-1', 'direction' => 'outgoing', 'status' => 'posted', 'category' => 'utilities', 'amount' => '100', 'currency' => 'ILS', 'movement_date' => '2026-05-10', 'method' => 'cash', 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $organization->id, 'number' => 'CP-2', 'direction' => 'outgoing', 'status' => 'posted', 'category' => 'supplier_payment', 'amount' => '999', 'currency' => 'ILS', 'movement_date' => '2026-05-11', 'method' => 'cash', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $partyId = DB::table('parties')->insertGetId([
            'organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Customer', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([['customer', 'we_owe', '50', null], ['customer', 'owed_to_us', '70', null], ['customer', 'we_owe', '30', 'pair-1']] as $index => [$side, $direction, $amount, $group]) {
            DB::table('party_adjustments')->insert([
                'organization_id' => $organization->id, 'party_id' => $partyId, 'number' => 'ADJ-'.$index, 'side' => $side, 'direction' => $direction,
                'amount' => $amount, 'currency' => 'ILS', 'adjustment_date' => '2026-05-12', 'reason' => 'test', 'status' => 'posted',
                'offset_group' => $group, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $staffId = DB::table('staff_members')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'Worker', 'basis' => 'month', 'rate' => 300,
            'currency' => 'ILS', 'started_on' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([['work', '300'], ['payment', '-300']] as $index => [$kind, $amount]) {
            DB::table('staff_entries')->insert([
                'organization_id' => $organization->id, 'staff_member_id' => $staffId, 'created_by' => auth()->id(),
                'request_id' => 'req-'.$index, 'kind' => $kind, 'occurred_on' => '2026-05-01', 'amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $totals = $this->getJson('/api/reports/income-statement?from=2026-05-01&to=2026-05-31')
            ->assertOk()
            ->assertJsonCount(1, 'data.months')
            ->assertJsonPath('data.notes.cost_sources.production_materials', 400)
            ->assertJsonPath('data.notes.cost_sources.invoice_snapshot', 0)
            ->assertJsonPath('data.notes.cost_sources.factory_snapshot', 0)
            ->json('data.totals');

        // Sales 1000 less the materials of the 100 sold (100 x 4); the 2 of overhead is the wages and bills below.
        $this->assertEquals(1000, $totals['revenue']);
        $this->assertEquals(400, $totals['cost_of_goods']);
        // A 50 discount given to the customer after the sale comes off; a 70 extra charge and a netting pair do not count here.
        $this->assertEquals(50, $totals['sales_discounts']);
        $this->assertEquals(550, $totals['gross_profit']);
        $this->assertEquals(100, $totals['expenses_total']);
        $this->assertEquals(100, $totals['expenses']['utilities']);
        $this->assertEquals(300, $totals['wages']);
        $this->assertEquals(150, $totals['net_profit']);
        $this->getJson('/api/reports/overview?from=2026-05-01&to=2026-05-31')->assertOk()
            ->assertJsonPath('data.profit_breakdown.net_sales', 950)
            ->assertJsonPath('data.profit_breakdown.cost_of_goods', 400)
            ->assertJsonPath('data.profit_breakdown.operating_expenses', 100)
            ->assertJsonPath('data.profit_breakdown.wages', 300);
    }

    public function test_factory_close_uses_approved_boundary_counts_and_purchase_lines(): void
    {
        $this->signIn();
        $warehouse = Warehouse::create(['code' => 'TEST', 'name' => 'Main', 'is_default' => true]);
        $product = Product::create(['type' => ProductType::RawMaterial, 'name' => 'Resin', 'unit' => 'kg', 'unit_price' => 10, 'cost_price' => 9, 'tax_rate' => 0]);
        $this->sale($product, 'P-1', 'issued', '2026-05-10', 100, 10, 9);
        DB::table('financial_documents')->where('number', 'P-1')->update(['kind' => 'purchase_invoice']);
        foreach (['2026-04-30' => 'approved', '2026-05-31' => 'draft'] as $date => $status) {
            $count = Stocktake::create(['count_date' => $date, 'status' => $status, 'created_by' => auth()->id()]);
            $count->lines()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'counted_quantity' => 10, 'unit_cost' => 4]);
        }
        $this->getJson('/api/reports/income-statement?from=2026-05-01&to=2026-05-31')
            ->assertOk()->assertJsonPath('data.factory.opening.materials', 40)
            ->assertJsonPath('data.factory.closing', null)
            ->assertJsonPath('data.factory.materials', 100)
            ->assertJsonPath('data.factory.goods', null);
    }

    public function test_factory_review_is_recalculated_and_saved_without_posting(): void
    {
        $this->signIn();
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 6, 'tax_rate' => 0]);
        $this->sale($product, 'S-99', 'issued', '2025-05-10', 1000, 100, 6);
        $data = ['from' => '2025-05-01', 'to' => '2025-05-31', 'currency' => 'ILS', 'sales' => 1000, 'expenses' => 0,
            'inputs' => [50, 250, 100, 30, 20, 100, 80, 50, 0, 100, 25, 15, 30, 10]];
        $this->postJson('/api/reports/factory-reviews', [...$data, 'sales' => 900])->assertUnprocessable();
        $this->postJson('/api/reports/factory-reviews', [...$data, 'inputs' => []])->assertUnprocessable();
        $this->postJson('/api/reports/factory-reviews', $data)->assertCreated()
            ->assertJsonPath('data.materials', 200)->assertJsonPath('data.manufactured', 310)
            ->assertJsonPath('data.sold', 380)->assertJsonPath('data.net', 590);
        $this->getJson('/api/reports/income-statement?from=2025-05-01&to=2025-05-31')->assertOk()
            ->assertJsonPath('data.factory.review.net', 590)->assertJsonPath('data.totals.net_profit', 400);
        $this->assertDatabaseCount('factory_profit_reviews', 1);
    }

    public function test_the_overview_compares_the_period_with_the_one_before_it(): void
    {
        $this->signIn();
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 6, 'tax_rate' => 0]);

        $this->sale($product, 'S-1', 'issued', '2026-04-10', 400, 10, 6);
        $this->sale($product, 'S-2', 'paid', '2026-05-10', 1000, 10, 6);

        $period = $this->getJson('/api/reports/overview?from=2026-05-01&to=2026-05-31')
            ->assertOk()
            ->assertJsonPath('data.previous_from', '2026-03-31')
            ->json('data.period');

        $this->assertEquals(1000, $period['revenue']['value']);
        $this->assertEquals(400, $period['revenue']['previous']);
    }

    public function test_profitability_ranks_products_and_customers_and_shows_a_loss(): void
    {
        $organization = $this->signIn();
        $bottle = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 6, 'tax_rate' => 0]);
        $cap = Product::create(['type' => ProductType::Product, 'name' => 'Cap', 'unit' => 'piece', 'unit_price' => 4, 'cost_price' => 6, 'tax_rate' => 0]);

        ProductionCostPeriod::create([
            'product_id' => $bottle->id, 'period' => '2026-05-01', 'quantity_produced' => '100',
            'material_unit_cost' => '4', 'overhead_unit_cost' => '2', 'unit_cost' => '6', 'wages_pool' => '0', 'expenses_pool' => '0',
        ]);

        $good = DB::table('parties')->insertGetId(['organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Good Customer', 'created_at' => now(), 'updated_at' => now()]);
        $poor = DB::table('parties')->insertGetId(['organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Poor Customer', 'created_at' => now(), 'updated_at' => now()]);

        $this->sale($bottle, 'S-1', 'issued', '2026-05-10', 1000, 100, 6, $good);
        $this->sale($cap, 'S-2', 'issued', '2026-05-11', 40, 10, 6, $poor);

        $products = $this->getJson('/api/reports/profitability?dimension=product&from=2026-05-01&to=2026-05-31')->assertOk()->json('data');

        $this->assertSame('Bottle', $products['rows'][0]['name']);
        $this->assertEquals(600, $products['rows'][0]['profit']);
        $this->assertSame('Cap', $products['rows'][1]['name']);
        $this->assertEquals(-20, $products['rows'][1]['profit']);
        $this->assertEquals(580, $products['totals']['profit']);

        $customers = $this->getJson('/api/reports/profitability?dimension=customer&from=2026-05-01&to=2026-05-31')->assertOk()->json('data');

        $this->assertSame('Good Customer', $customers['rows'][0]['name']);
        $this->assertEquals(60.0, $customers['rows'][0]['margin']);
        $this->assertSame('Poor Customer', $customers['rows'][1]['name']);

        $order = DB::table('trade_documents')->insertGetId([
            'organization_id' => $organization->id, 'party_id' => $good, 'kind' => 'sales_order',
            'number' => 'SO-7', 'status' => 'invoiced', 'issue_date' => '2026-04-10', 'currency' => 'ILS',
        ]);
        DB::table('trade_document_conversions')->insert([
            'organization_id' => $organization->id, 'trade_document_id' => $order,
            'financial_document_id' => DB::table('financial_documents')->where('organization_id', $organization->id)->where('number', 'S-1')->value('id'),
        ]);
        $this->getJson('/api/reports/profitability?dimension=order&from=2026-05-01&to=2026-05-31')
            ->assertOk()->assertJsonCount(1, 'data.rows')->assertJsonPath('data.rows.0.name', 'SO-7')
            ->assertJsonPath('data.rows.0.production_cost', 600)
            ->assertJsonPath('data.rows.0.production_profit', 400)
            ->assertJsonPath('data.totals.profit', 600);
    }

    public function test_sales_and_discount_reports_filter_currency_units_and_tenant(): void
    {
        $other = $this->signIn();
        $foreignProduct = Product::create(['type' => ProductType::Product, 'name' => 'Foreign product', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 6, 'tax_rate' => 0]);
        $this->sale($foreignProduct, 'OTHER-1', 'issued', '2026-05-31', 99999, 1, 6);
        DB::table('financial_documents')->where('organization_id', $other->id)->where('number', 'OTHER-1')->update(['currency' => 'EUR']);

        $organization = $this->signIn();
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Synthetic bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 6, 'tax_rate' => 0]);
        $party = DB::table('parties')->insertGetId([
            'organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Synthetic customer',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([
            ['ILS-1', 'ILS', 'issued', '2026-05-01', 100, 10, 'piece', 10],
            ['ILS-2', 'ILS', 'paid', '2026-05-31', 200, 2, 'box', 20],
            ['USD-1', 'USD', 'issued', '2026-05-31', 50, 5, 'piece', 5],
            ['USD-DRAFT', 'USD', 'draft', '2026-05-10', 999, 1, 'piece', 99],
            ['USD-AFTER', 'USD', 'issued', '2026-06-01', 900, 1, 'piece', 90],
        ] as [$number, $currency, $status, $date, $gross, $quantity, $unit, $discount]) {
            $this->sale($product, $number, $status, $date, $gross, $quantity, 6, $party);
            $id = DB::table('financial_documents')->where('organization_id', $organization->id)->where('number', $number)->value('id');
            DB::table('financial_documents')->where('id', $id)->update(['currency' => $currency, 'total' => $gross - $discount]);
            DB::table('financial_document_lines')->where('financial_document_id', $id)->update(['line_discount' => $discount, 'unit_snapshot' => $unit]);
        }
        foreach (['ILS' => 7, 'USD' => 3] as $currency => $amount) {
            DB::table('party_adjustments')->insert([
                'organization_id' => $organization->id, 'party_id' => $party, 'number' => 'ADJ-'.$currency,
                'side' => 'customer', 'direction' => 'we_owe', 'amount' => $amount, 'currency' => $currency,
                'adjustment_date' => '2026-05-31', 'reason' => 'Synthetic reduction', 'status' => 'posted',
                'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $period = '?from=2026-05-01&to=2026-05-31';
        $this->getJson('/api/reports/sales'.$period)->assertOk()
            ->assertJsonPath('data.currency', 'ILS')->assertJsonPath('data.available_currencies', ['ILS', 'USD'])
            ->assertJsonPath('data.totals.revenue', 270)->assertJsonPath('data.totals.invoices', 2)
            ->assertJsonPath('data.totals.after_sale_discounts', 7)
            ->assertJsonPath('data.products.0.quantity', null);
        $this->getJson('/api/reports/sales'.$period.'&currency=USD')->assertOk()
            ->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.totals.revenue', 45)
            ->assertJsonPath('data.totals.invoices', 1)->assertJsonPath('data.totals.after_sale_discounts', 3)
            ->assertJsonPath('data.products.0.quantity', 5)->assertJsonPath('data.products.0.unit', 'piece');
        $this->getJson('/api/reports/discounts'.$period)->assertOk()
            ->assertJsonPath('data.currency', 'ILS')->assertJsonPath('data.totals.total', 37);
        $this->getJson('/api/reports/discounts'.$period.'&currency=USD')->assertOk()
            ->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.totals.total', 8)
            ->assertJsonPath('data.totals.on_invoices', 5)->assertJsonPath('data.totals.after_sale', 3);
        $this->getJson('/api/reports/sales'.$period.'&currency=INVALID')->assertUnprocessable();

        $limited = User::factory()->create();
        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'Purchases reports only', 'base_role' => 'employee',
            'is_custom' => true, 'permissions' => json_encode(['reports.view', 'finance.purchases.view'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $organization->users()->attach($limited->id, ['role' => 'employee', 'workspace_role_id' => $role]);
        $this->actingAs($limited)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson('/api/reports/sales'.$period)->assertForbidden();
        $this->getJson('/api/reports/discounts'.$period)->assertForbidden();
    }

    public function test_the_sales_report_gives_months_customers_products_and_discounts(): void
    {
        $organization = $this->signIn();
        $bottle = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 6, 'tax_rate' => 0]);
        $customer = DB::table('parties')->insertGetId(['organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Good Customer', 'created_at' => now(), 'updated_at' => now()]);

        $this->sale($bottle, 'S-1', 'issued', '2026-04-10', 400, 40, 6, $customer);
        $this->sale($bottle, 'S-2', 'paid', '2026-05-10', 1000, 100, 6, $customer);
        $this->sale($bottle, 'S-3', 'superseded', '2026-05-12', 999, 99, 6, $customer);

        $data = $this->getJson('/api/reports/sales?from=2026-04-01&to=2026-05-31')->assertOk()->json('data');

        $this->assertEquals(1400, $data['totals']['revenue']);
        $this->assertSame(2, $data['totals']['invoices']);
        $this->assertEquals(700, $data['totals']['average_invoice']);
        $this->assertCount(2, $data['months']);
        $this->assertSame('Good Customer', $data['customers'][0]['name']);
        $this->assertSame('Bottle', $data['products'][0]['name']);
    }

    public function test_the_aging_report_lists_who_owes_us_and_whom_we_owe_by_age(): void
    {
        $organization = $this->signIn();
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 6, 'tax_rate' => 0]);

        $customer = DB::table('parties')->insertGetId(['organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Late Customer', 'created_at' => now(), 'updated_at' => now()]);
        $supplier = DB::table('parties')->insertGetId(['organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Supplier Co', 'created_at' => now(), 'updated_at' => now()]);

        foreach ([$customer => 'customer', $supplier => 'supplier'] as $id => $role) {
            DB::table('party_roles')->insert(['party_id' => $id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->sale($product, 'S-1', 'issued', now()->subDays(100)->toDateString(), 500, 50, 6, $customer);

        $customers = $this->getJson('/api/reports/aging?side=customer')->assertOk()->json('data');

        $this->assertCount(1, $customers['rows']);
        $this->assertSame('Late Customer', $customers['rows'][0]['name']);
        $this->assertEquals(500, $customers['rows'][0]['total']);
        $this->assertEquals(500, $customers['rows'][0]['over_60']);
        $this->assertEquals(500, $customers['totals']['over_60']);

        $this->assertCount(0, $this->getJson('/api/reports/aging?side=supplier')->assertOk()->json('data.rows'));
    }

    public function test_cash_box_includes_pending_cheques_in_recorded_settlements_not_physical_cash(): void
    {
        $organization = $this->signIn();
        $from = now()->subDays(10)->toDateString();
        $to = now()->toDateString();
        $before = now()->subDays(11)->toDateString();

        foreach ([
            ['C1', 'incoming', 'posted', 'cash', null, 1000, $before],
            ['C2', 'incoming', 'posted', 'cash', null, 500, $from],
            ['C3', 'outgoing', 'posted', 'bank_transfer', null, 200, $from],
            ['C4', 'incoming', 'posted', 'check', 'pending', 700, $from],
            ['C5', 'incoming', 'posted', 'check', 'cleared', 100, $from],
            ['C6', 'incoming', 'posted', 'check', 'bounced', 900, $from],
            ['C7', 'outgoing', 'reversed', 'cash', null, 800, $from],
            ['C8', 'incoming', 'draft', 'cash', null, 900, $from],
        ] as [$number, $direction, $status, $method, $checkStatus, $amount, $date]) {
            DB::table('cash_movements')->insert([
                'organization_id' => $organization->id, 'number' => $number, 'direction' => $direction,
                'status' => $status, 'category' => 'other', 'amount' => $amount, 'currency' => 'ILS',
                'movement_date' => $date, 'method' => $method, 'check_status' => $checkStatus,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $staffId = DB::table('staff_members')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'Worker', 'basis' => 'month', 'rate' => 300,
            'currency' => 'ILS', 'started_on' => $before, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('staff_entries')->insert([
            'organization_id' => $organization->id, 'staff_member_id' => $staffId, 'created_by' => auth()->id(),
            'request_id' => 'cash-box-staff-payment', 'kind' => 'payment', 'occurred_on' => $from,
            'amount' => -100, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $data = $this->getJson('/api/reports/cash-box?from='.$from.'&to='.$to)->assertOk()->json('data');
        $this->assertEquals(1000, $data['opening']);
        $this->assertEquals(1300, $data['incoming']);
        $this->assertEquals(300, $data['outgoing']);
        $this->assertEquals(2000, $data['closing']);
        $this->assertEquals(2000, $data['today']);
        $this->assertEquals(400, $data['physical']['net_if_staff_cash']);
        $this->assertEquals(700, $data['pending_in']);
        $this->assertEquals(100, $data['staff_paid']);
        $sources = collect($data['sources'])->keyBy('key');
        $this->assertEquals(4, $sources['cash']['count']);
        $this->assertEquals(1300, $sources['cash']['incoming']);
        $this->assertEquals(200, $sources['cash']['outgoing']);
        $this->assertEquals(1, $sources['staff']['count']);
        $this->assertEquals(100, $sources['staff']['outgoing']);
        $this->assertEquals($data['incoming'], $sources->sum('incoming'));
        $this->assertEquals($data['outgoing'], $sources->sum('outgoing'));

        $review = $this->getJson('/api/reports/cash-box/review?from='.$from.'&to='.$to)
            ->assertOk()->assertJsonPath('data.statement.total', 5)->json('data');
        $this->assertEquals(2000, $review['statement']['data'][4]['running_balance']);
        $filtered = $this->getJson('/api/reports/cash-box/review?from='.$from.'&to='.$to.'&method=staff_unspecified')
            ->assertOk()->assertJsonPath('data.statement.total', 1)->json('data');
        $this->assertEquals(2000, $filtered['statement']['data'][0]['running_balance']);

        $next = now()->subDays(9)->toDateString();
        $later = $this->getJson('/api/reports/cash-box?from='.$next.'&to='.$to)->assertOk()->json('data');
        $this->assertEquals(2000, $later['opening']);
        $this->assertEquals(0, $later['incoming']);
        $this->assertEquals(0, $later['outgoing']);
        $this->assertEquals(2000, $later['closing']);
        $this->assertEquals(700, $later['pending_in']);
    }

    public function test_cash_box_recalculates_selected_period_and_keeps_today_separate(): void
    {
        $organization = $this->signIn();
        $first = now()->subDays(20)->toDateString();
        $second = now()->subDays(10)->toDateString();
        $today = now()->toDateString();

        foreach ([
            ['P1', 'incoming', 1000, $first],
            ['P2', 'outgoing', 400, $second],
            ['P3', 'incoming', 50, $today],
        ] as [$number, $direction, $amount, $date]) {
            DB::table('cash_movements')->insert([
                'organization_id' => $organization->id, 'number' => $number, 'direction' => $direction,
                'status' => 'posted', 'category' => 'other', 'amount' => $amount, 'currency' => 'ILS',
                'movement_date' => $date, 'method' => 'cash', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $early = $this->getJson('/api/reports/cash-box?from='.$first.'&to='.$first)->assertOk()->json('data');
        $this->assertEquals(1000, $early['closing']);
        $this->assertEquals(1000, $early['incoming']);
        $this->assertEquals(0, $early['outgoing']);
        $this->assertEquals(650, $early['today']);

        $later = $this->getJson('/api/reports/cash-box?from='.$second.'&to='.$second)->assertOk()->json('data');
        $this->assertEquals(1000, $later['opening']);
        $this->assertEquals(400, $later['outgoing']);
        $this->assertEquals(600, $later['closing']);
        $this->assertEquals(650, $later['today']);

        $full = $this->getJson('/api/reports/cash-box?from='.$first.'&to='.$today)->assertOk()->json('data');
        $day = $this->getJson('/api/reports/cash-box?from='.$today.'&to='.$today)->assertOk()->json('data');
        $this->assertEquals(650, $full['closing']);
        $this->assertEquals(650, $day['closing']);
        $this->assertEquals(1050, $full['incoming']);
        $this->assertEquals(50, $day['incoming']);
        $this->assertEquals(0, $day['outgoing']);
    }

    public function test_review_converts_only_confirmed_standalone_supplier_differences_once(): void
    {
        $organization = $this->signIn();
        $date = now()->toDateString();
        $party = DB::table('parties')->insertGetId([
            'organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Supplier', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('party_roles')->insert(['party_id' => $party, 'role' => 'supplier', 'created_at' => now(), 'updated_at' => now()]);
        $adjustment = DB::table('party_adjustments')->insertGetId([
            'organization_id' => $organization->id, 'party_id' => $party, 'number' => 'ADJ-REVIEW', 'side' => 'supplier',
            'direction' => 'owed_to_us', 'amount' => 500, 'currency' => 'ILS', 'adjustment_date' => $date,
            'reason' => 'Recorded as difference', 'status' => 'posted', 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->getJson('/api/reports/cash-box/review?from='.$date.'&to='.$date)
            ->assertOk()->assertJsonPath('data.adjustments.total', 1)
            ->assertJsonPath('data.possible_outgoing', 500);
        $url = '/api/reports/cash-box/review/'.$adjustment.'/convert';
        $payload = ['method' => 'cash', 'amount' => 500, 'date' => $date, 'confirmed' => true];
        $this->postJson($url, [...$payload, 'confirmed' => false])->assertUnprocessable();
        $this->assertDatabaseHas('party_adjustments', ['id' => $adjustment, 'status' => 'posted']);
        $this->postJson($url, $payload)->assertOk();
        $this->assertDatabaseHas('party_adjustments', ['id' => $adjustment, 'status' => 'voided']);
        $this->assertDatabaseHas('cash_movements', ['party_id' => $party, 'category' => 'supplier_payment', 'amount' => 500, 'status' => 'posted']);
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->assertEquals(1, DB::table('cash_movements')->where('party_id', $party)->where('status', 'posted')->count());
        $this->getJson('/api/reports/cash-box?from='.$date.'&to='.$date)
            ->assertOk()->assertJsonPath('data.closing', -500);
        $this->getJson('/api/reports/cash-box/review?from='.$date.'&to='.$date)
            ->assertOk()->assertJsonPath('data.statement.total', 1)
            ->assertJsonPath('data.statement.data.0.movement_day', $date)
            ->assertJsonPath('data.adjustments.total', 0);
    }

    public function test_cash_review_similar_payment_warns_with_reference_and_requires_distinct_confirmation(): void
    {
        $organization = $this->signIn();
        $date = now()->subMonth()->toDateString();
        $party = DB::table('parties')->insertGetId([
            'organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Historical customer', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('party_roles')->insert(['party_id' => $party, 'role' => 'customer', 'created_at' => now(), 'updated_at' => now()]);
        $adjustment = DB::table('party_adjustments')->insertGetId([
            'organization_id' => $organization->id, 'party_id' => $party, 'number' => 'ADJ-HISTORIC', 'side' => 'customer',
            'direction' => 'we_owe', 'amount' => 1000, 'currency' => 'ILS', 'adjustment_date' => $date,
            'reason' => 'Old payment', 'status' => 'posted', 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cash_movements')->insert([
            'organization_id' => $organization->id, 'party_id' => $party, 'number' => 'RCV-EXISTING',
            'direction' => 'incoming', 'category' => 'customer_receipt', 'status' => 'posted', 'amount' => 1000,
            'currency' => 'ILS', 'movement_date' => $date, 'method' => 'other', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $url = '/api/reports/cash-box/review/'.$adjustment.'/convert';
        $payload = ['method' => 'cash', 'amount' => 1000, 'date' => $date, 'confirmed' => true];
        $response = $this->postJson($url, $payload)->assertUnprocessable()
            ->assertJsonPath('error_codes.adjustment.0', 'cash_review_similar_payment')
            ->assertJsonPath('safe_errors.adjustment', true);
        $this->assertStringContainsString('RCV-EXISTING', $response->json('errors.adjustment.0'));
        $this->assertDatabaseHas('party_adjustments', ['id' => $adjustment, 'status' => 'posted']);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->postJson($url, [...$payload, 'acknowledge_similar' => true])->assertOk();
        $this->assertDatabaseHas('party_adjustments', ['id' => $adjustment, 'status' => 'voided']);
        $this->assertDatabaseCount('cash_movements', 2);
        $this->postJson($url, [...$payload, 'acknowledge_similar' => true])->assertUnprocessable();
        $this->assertDatabaseCount('cash_movements', 2);
    }

    public function test_cash_review_batch_is_atomic_and_converts_full_selected_amounts(): void
    {
        $organization = $this->signIn();
        $date = now()->toDateString();
        $party = DB::table('parties')->insertGetId([
            'organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Supplier', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('party_roles')->insert(['party_id' => $party, 'role' => 'supplier', 'created_at' => now(), 'updated_at' => now()]);
        $entries = [];
        foreach ([120, 80] as $amount) {
            $id = DB::table('party_adjustments')->insertGetId([
                'organization_id' => $organization->id, 'party_id' => $party, 'number' => 'ADJ-BATCH-'.$amount, 'side' => 'supplier',
                'direction' => 'owed_to_us', 'amount' => $amount, 'currency' => 'ILS', 'adjustment_date' => $date,
                'reason' => 'Actual payment', 'status' => 'posted', 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $entries[] = ['id' => $id, 'amount' => $amount, 'date' => $date];
        }

        $url = '/api/reports/cash-box/review/convert-batch';
        $payload = ['method' => 'cash', 'confirmed' => true, 'entries' => $entries];
        // Bank transfers require independent approval; the atomic conversion must not bypass it.
        $this->postJson($url, [...$payload, 'method' => 'bank_transfer'])->assertUnprocessable();
        $this->postJson($url, [...$payload, 'confirmed' => false])->assertUnprocessable();
        $this->postJson($url, [...$payload, 'entries' => [$entries[0], [...$entries[1], 'amount' => 81]]])->assertUnprocessable();
        $this->assertEquals(2, DB::table('party_adjustments')->where('party_id', $party)->where('status', 'posted')->count());
        $this->assertEquals(0, DB::table('cash_movements')->where('party_id', $party)->count());

        $this->postJson($url, $payload)->assertOk()->assertJsonPath('data.count', 2);
        $this->assertEquals(2, DB::table('party_adjustments')->where('party_id', $party)->where('status', 'voided')->count());
        // Same-day cash payments can be consolidated; exclude the posted audit reversal.
        $this->assertEquals(200, DB::table('cash_movements')->where('party_id', $party)->where('status', 'posted')->whereNull('reversal_of_id')->sum('amount'));
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->getJson('/api/reports/cash-box?from='.$date.'&to='.$date)
            ->assertOk()->assertJsonPath('data.closing', -200);
    }

    public function test_partner_cash_box_counts_actual_cash_but_not_approved_profit_and_respects_corrections(): void
    {
        $organization = $this->signIn();
        $date = now()->toDateString();
        $earlier = now()->subDay()->toDateString();
        $url = '/api/finance/partners';
        $first = $this->postJson($url, ['name' => 'First', 'ownership_percent' => 60, 'profit_percent' => 60])->assertOk()->json('data.id');
        $second = $this->postJson($url, ['name' => 'Second', 'ownership_percent' => 40, 'profit_percent' => 40])->assertOk()->json('data.id');
        $this->postJson($url, ['name' => 'Extra', 'ownership_percent' => 1, 'profit_percent' => 1])->assertUnprocessable();

        $distribution = ['period_from' => $earlier, 'period_to' => $date, 'occurred_on' => $date, 'amount' => 1000, 'confirmed' => true];
        $distributionId = $this->postJson($url.'/distributions', $distribution)->assertOk()->json('data.id');
        $this->postJson($url.'/distributions', $distribution)->assertUnprocessable();
        $report = '/api/reports/cash-box?from='.$date.'&to='.$date;
        $this->getJson($report)->assertOk()->assertJsonPath('data.closing', 0);

        $movement = ['partner_id' => $first, 'kind' => 'capital_deposit', 'amount' => 2000, 'occurred_on' => $earlier, 'method' => 'cash', 'confirmed' => true];
        $this->postJson($url.'/entries', $movement)->assertOk();
        $movement = [...$movement, 'kind' => 'profit_payment', 'occurred_on' => $date, 'amount' => 300];
        $this->postJson($url.'/entries', [...$movement, 'confirmed' => false])->assertUnprocessable();
        $id = $this->postJson($url.'/entries', $movement)->assertOk()->json('data.id');
        $this->postJson($url.'/entries', [...$movement, 'partner_id' => $second, 'kind' => 'draw', 'amount' => 50])->assertOk();
        $this->getJson($report)->assertOk()->assertJsonPath('data.opening', 2000)->assertJsonPath('data.outgoing', 350)->assertJsonPath('data.closing', 1650);
        $replacement = $this->patchJson($url.'/entries/'.$id, [...$movement, 'amount' => 250])->assertOk()->json('data.id');
        $this->getJson($report)->assertOk()->assertJsonPath('data.outgoing', 300)->assertJsonPath('data.closing', 1700);
        $review = $this->getJson('/api/reports/cash-box/review?from='.$date.'&to='.$date.'&category=partner_profit_payment')->assertOk()->json('data.statement');
        $this->assertEquals(1, $review['total']);
        $this->assertEquals(250, $review['data'][0]['outgoing']);
        $this->assertSame('partner', $review['data'][0]['source']);

        $partners = collect($this->getJson($url.'?from='.$earlier.'&to='.$date)->assertOk()->json('data.partners'))->keyBy('id');
        $this->assertEquals(600, $partners[$first]['profit']);
        $this->assertEquals(350, $partners[$first]['remaining']);
        $this->assertEquals(350, $partners[$second]['remaining']);

        $periodOnly = $this->getJson($url.'?from='.$date.'&to='.$date.'&partner_id='.$first)->assertOk()->json('data');
        $this->assertSame($date, $periodOnly['from']);
        $this->assertEquals(1, $periodOnly['prior_count']);
        $this->assertEquals(0, $periodOnly['period_totals']['capital']);
        $this->assertEquals(250, $periodOnly['period_totals']['paid']);
        $this->assertEquals(600, $periodOnly['period_totals']['profit']);
        $this->assertEquals(2, $periodOnly['entries']['total']);
        $this->assertEquals(2000, collect($periodOnly['partners'])->firstWhere('id', $first)['capital']);
        $previous = $this->getJson($url.'?from='.$earlier.'&to='.$earlier.'&partner_id='.$first)->assertOk()->json('data');
        $this->assertEquals(2000, $previous['period_totals']['capital']);
        $this->assertEquals(0, $previous['period_totals']['paid']);
        $this->assertEquals(1, $previous['entries']['total']);

        $ledger = '/api/reports/ledger/';
        $range = '?from='.$earlier.'&to='.$date.'&currency=ILS';
        $balance = $this->getJson($ledger.'balance-sheet'.$range)->assertOk()->json('data');
        $this->assertTrue($balance['balanced']);
        $this->assertEquals(1700, collect($balance['assets'])->firstWhere('code', '1000')['amount']);
        $this->assertEquals(700, collect($balance['liabilities'])->firstWhere('code', '2300')['amount']);
        $this->assertEquals(2000, collect($balance['equity'])->firstWhere('code', '3010')['amount']);
        $this->assertEquals(-1000, collect($balance['equity'])->firstWhere('code', '3100')['amount']);
        $this->getJson($ledger.'trial-balance'.$range)->assertOk()->assertJsonPath('data.balanced', true);
        $this->getJson($ledger.'income-statement'.$range)->assertOk()->assertJsonPath('data.net_profit', 0);
        $review = $this->getJson('/api/reports/income-statement?from='.$earlier.'&to='.$date)
            ->assertOk()->assertJsonPath('data.partners.period.profit', 1000)
            ->assertJsonPath('data.partners.period.capital', 2000)->json('data.reconciliation');
        $this->assertEquals(0, $review['net']);
        $this->assertEquals(0, $review['by_assets']);
        $this->assertEquals(1000, $review['equity_change']);
        $this->assertEquals(1700, $review['cash_change']);
        $this->assertEquals(1700, array_sum(array_column($review['effects'], 'amount')));
        $this->assertTrue($review['balanced']);
        $lines = $this->getJson($ledger.'entries'.$range.'&account=2300')->assertOk()->json('data');
        $this->assertSame('/app/finance/partners', $lines[0]['source_url']);

        $this->deleteJson($url.'/entries/'.$replacement)->assertOk();
        $this->getJson($report)->assertOk()->assertJsonPath('data.outgoing', 50)->assertJsonPath('data.closing', 1950);
        $this->deleteJson($url.'/distributions/'.$distributionId)->assertOk();
        $this->getJson($report)->assertOk()->assertJsonPath('data.closing', 1950);
        $balance = $this->getJson($ledger.'balance-sheet'.$range)->assertOk()->json('data');
        $this->assertTrue($balance['balanced']);
        $this->assertEquals(1950, collect($balance['assets'])->firstWhere('code', '1000')['amount']);
        $this->assertEquals(50, collect($balance['assets'])->firstWhere('code', '2300')['amount']);
        $this->assertNull(collect($balance['liabilities'])->firstWhere('code', '2300'));
        $this->assertEquals(2000, $balance['equity_total']);
        $this->assertDatabaseCount('cash_movements', 0);

        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $entries = DB::table('ledger_entries')->where('source_type', 'partner')->count();
        foreach (FinancePartnerEntry::query()->get() as $source) {
            $this->assertNull(app(LedgerPostingService::class)->sync($source));
        }
        $this->assertEquals($entries, DB::table('ledger_entries')->where('source_type', 'partner')->count());
    }

    public function test_electricity_breakdown_uses_items_and_verified_legacy_components_without_changing_cash(): void
    {
        $organization = $this->signIn();
        $date = now()->toDateString();
        $rows = [
            ['operating_expense', null, 'دفعة كهرباء', 100, 'posted'],
            ['utilities', null, 'شحن كهرباء - مستورد من حسابات مصنع الامانة', 200, 'posted'],
            ['operating_expense', 'كهرباء', null, 300, 'posted'],
            ['operating_expense', null, 'مصاريف نثرية: كهرباء 75 | تنظيف 25', 100, 'posted'],
            ['utilities', null, 'كهرباء وماء', 500, 'posted'],
            ['operating_expense', null, 'مصاريف نثرية: كهرباء 10 | تنظيف 20', 100, 'posted'],
            ['utilities', null, 'مياه', 400, 'posted'],
            ['utilities', null, null, 50, 'posted'],
            ['operating_expense', null, 'كهرباء', 900, 'draft'],
        ];

        foreach ($rows as $index => [$category, $item, $notes, $amount, $status]) {
            DB::table('cash_movements')->insert([
                'organization_id' => $organization->id,
                'number' => 'EL-'.$index,
                'direction' => 'outgoing',
                'status' => $status,
                'category' => $category,
                'amount' => $amount,
                'currency' => 'ILS',
                'movement_date' => $date,
                'method' => 'cash',
                'cost_center' => $item,
                'notes' => $notes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $range = '?from='.$date.'&to='.$date;
        $cash = $this->getJson('/api/reports/cash-box'.$range)->assertOk()->json('data');
        $this->assertEquals(1750, $cash['outgoing']);
        $this->assertArrayNotHasKey('electricity', $cash);
        $income = $this->getJson('/api/reports/income-statement'.$range)->assertOk()->json('data');
        $this->assertEquals(675, $income['electricity']['total']);
        $this->assertEquals(1750, $income['totals']['expenses_total']);
        $this->assertDatabaseCount('cash_movements', 9);
    }

    public function test_cash_audit_reconciles_months_and_flags_candidates_without_mutating_records(): void
    {
        $organization = $this->signIn();
        $party = DB::table('parties')->insertGetId([
            'organization_id' => $organization->id, 'type' => 'company', 'company_name' => 'Audit customer', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rows = [
            ['2026-01-10', 'incoming', 'customer_receipt', 100, 'posted'],
            ['2026-01-10', 'incoming', 'customer_receipt', 100, 'posted'],
            ['2026-02-10', 'outgoing', 'operating_expense', 250, 'posted'],
            ['2026-02-10', 'outgoing', 'operating_expense', 60, 'draft'],
        ];
        foreach ($rows as $index => [$date, $direction, $category, $amount, $status]) {
            DB::table('cash_movements')->insert([
                'organization_id' => $organization->id, 'party_id' => $index < 2 ? $party : null,
                'number' => 'AUDIT-'.$index, 'direction' => $direction, 'category' => $category, 'status' => $status,
                'amount' => $amount, 'currency' => 'ILS', 'method' => 'cash', 'movement_date' => $date,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $audit = $this->getJson('/api/reports/cash-box/audit?from=2026-01-01&to=2026-02-28')->assertOk()->json('data');
        $this->assertEquals(200, $audit['months'][0]['closing']);
        $this->assertEquals(200, $audit['months'][1]['opening']);
        $this->assertEquals(-50, $audit['closing']);
        $this->assertEquals(0, $audit['monthly_difference']);
        $this->assertSame('2026-02', $audit['first_negative_month']);
        $this->assertEquals(1, $audit['duplicate_count']);
        $this->assertEquals(2, $audit['duplicates'][0]['count']);
        $this->assertEquals(60, $audit['drafts'][0]['amount']);
        $this->assertDatabaseCount('cash_movements', 4);
    }

    public function test_cash_audit_flags_endorsed_cheque_status_mismatch_without_changing_balance(): void
    {
        $organization = $this->signIn();
        $date = now()->toDateString();
        $make = function (string $number, string $direction, int $amount, string $status, string $check, ?int $link = null) use ($organization, $date): int {
            return DB::table('cash_movements')->insertGetId([
                'organization_id' => $organization->id, 'number' => $number,
                'direction' => $direction, 'status' => 'posted',
                'category' => $direction === 'incoming' ? 'customer_receipt' : 'supplier_payment',
                'amount' => $amount, 'currency' => 'ILS', 'method' => 'check', 'movement_date' => $date,
                'check_number' => $check, 'check_bank' => 'Test bank', 'check_due_date' => $date,
                'check_status' => $status, 'method_details' => $link ? json_encode(['endorsed_movement_id' => $link]) : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        };
        $receipt = $make('CHEQUE-IN', 'incoming', 500, 'cleared', '123');
        $make('CHEQUE-OUT', 'outgoing', 500, 'pending', '123', $receipt);
        $make('CHEQUE-LEGACY-IN', 'incoming', 200, 'cleared', '456');
        $make('CHEQUE-LEGACY-OUT', 'outgoing', 200, 'cleared', '456');
        $make('CHEQUE-UNLINKED', 'incoming', 100, 'cleared', '789');

        $audit = $this->getJson('/api/reports/cash-box/audit?from='.$date.'&to='.$date)->assertOk()->json('data');
        $this->assertEquals(100, $audit['net']);
        $this->assertEquals(500, $audit['cheques']['positive']);
        $this->assertEquals(1, $audit['cheques']['pair_count']);
        $this->assertSame('linked', $audit['cheques']['pairs'][0]['match']);
        $this->assertEquals(100, $audit['cheques']['unlinked_total']);
        $this->assertEquals(1, $audit['cheques']['unlinked_count']);
        $this->assertDatabaseCount('cash_movements', 5);
        $this->assertDatabaseHas('cash_movements', ['number' => 'CHEQUE-OUT', 'check_status' => 'pending']);

        foreach ([['incoming', 300], ['outgoing', 120]] as $index => [$direction, $amount]) {
            DB::table('cash_movements')->insert([
                'organization_id' => $organization->id, 'number' => 'OTHER-'.$index,
                'direction' => $direction, 'status' => 'posted',
                'category' => $direction === 'incoming' ? 'customer_receipt' : 'supplier_payment',
                'amount' => $amount, 'currency' => 'ILS', 'method' => 'other', 'movement_date' => $date,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $audit = $this->getJson('/api/reports/cash-box/audit?from='.$date.'&to='.$date)->assertOk()->json('data');
        $this->assertEquals(280, $audit['net']);
        $this->assertEquals(300, $audit['cheques']['other']['incoming']);
        $this->assertEquals(120, $audit['cheques']['other']['outgoing']);
        $this->assertEquals(180, $audit['cheques']['other']['net']);
        $this->assertEquals(2, $audit['cheques']['other']['count']);
        $this->assertDatabaseCount('cash_movements', 7);
        $physical = $this->getJson('/api/reports/cash-box?from='.$date.'&to='.$date)->assertOk()->json('data.physical');
        $this->assertEquals(0, $physical['net']);
        $this->assertEquals(500, $physical['endorsed_in']);
        $this->assertEquals(500, $physical['endorsed_out']);
        $this->postJson('/api/reports/cash-box/physical/'.$receipt, ['destination' => 'cash', 'settled_on' => $date, 'confirmed' => true])->assertUnprocessable();
        $unlinked = DB::table('cash_movements')->where('number', 'CHEQUE-UNLINKED')->value('id');
        $this->postJson('/api/reports/cash-box/physical/'.$unlinked, ['destination' => 'cash', 'settled_on' => $date, 'confirmed' => true])->assertOk();
        $this->assertEquals(100, $this->getJson('/api/reports/cash-box?from='.$date.'&to='.$date)->assertOk()->json('data.physical.net'));
        $this->postJson('/api/reports/cash-box/physical/'.$unlinked, ['destination' => 'noncash', 'settled_on' => $date, 'confirmed' => true])->assertOk();
        $this->assertEquals(0, $this->getJson('/api/reports/cash-box?from='.$date.'&to='.$date)->assertOk()->json('data.physical.net'));
        $this->assertDatabaseCount('cash_movements', 7);
    }

    public function test_legacy_other_batch_preserves_vouchers_and_audits_prior_year_effect(): void
    {
        $organization = $this->signIn();
        $from = '2024-01-01';
        $to = '2024-12-31';
        $make = function (string $number, string $direction, string $date, int $amount, string $method = 'other') use ($organization): int {
            return DB::table('cash_movements')->insertGetId([
                'organization_id' => $organization->id, 'number' => $number,
                'direction' => $direction, 'status' => 'posted',
                'category' => $direction === 'incoming' ? 'customer_receipt' : 'supplier_payment',
                'amount' => $amount, 'currency' => 'ILS', 'method' => $method, 'movement_date' => $date,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        };
        $make('PRIOR-OTHER', 'outgoing', '2023-12-31', 700);
        $receipt = $make('LEGACY-IN', 'incoming', '2024-01-01', 500);
        $payment = $make('LEGACY-OUT', 'outgoing', '2024-01-02', 200);
        $cashPayment = $make('CASH-CODED', 'outgoing', '2024-01-03', 500, 'cash');
        $query = '?from='.$from.'&to='.$to;
        $data = $this->getJson('/api/reports/cash-box'.$query)->assertOk()->json('data');
        $this->assertEquals(-700, $data['other_bridge']['opening_effect']);
        $this->assertEquals(300, $data['other_bridge']['net']);
        $this->assertEquals(-500, $data['other_bridge']['closing_without_other']);
        $this->assertEquals(-500, $data['physical']['net']);
        $review = $data['physical']['other_review'];
        $this->assertSame(2, $review['count']);
        $this->assertEquals(500, $review['incoming']);
        $this->assertEquals(200, $review['outgoing']);
        $audit = $this->getJson('/api/reports/cash-box/audit'.$query)->assertOk()->json('data');
        $this->assertEquals(-500, $audit['months'][11]['closing_without_other']);

        $url = '/api/reports/cash-box/physical-other-batch';
        $body = ['from' => $from, 'to' => $to, 'fingerprint' => $review['fingerprint'], 'notes' => 'Verified noncash settlements', 'confirmed' => true];
        $this->postJson($url, [...$body, 'fingerprint' => str_repeat('0', 64)])->assertUnprocessable();
        $this->assertDatabaseCount('cash_settlement_confirmations', 0);
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.count', 2);
        $this->assertDatabaseHas('cash_settlement_confirmations', ['cash_movement_id' => $receipt, 'destination' => 'noncash', 'notes' => $body['notes']]);
        $this->assertDatabaseHas('cash_settlement_confirmations', ['cash_movement_id' => $payment, 'destination' => 'noncash']);
        $this->assertDatabaseCount('cash_movements', 4);
        $this->assertDatabaseHas('cash_movements', ['id' => $receipt, 'method' => 'other', 'amount' => 500]);
        $this->postJson($url, $body)->assertUnprocessable();
        $after = $this->getJson('/api/reports/cash-box'.$query)->assertOk()->json('data');
        $this->assertSame(0, $after['physical']['other_review']['count']);
        $this->assertEquals($data['closing'], $after['closing']);
        $this->assertEquals($data['physical']['net'], $after['physical']['net']);

        // A standalone noncash classification can later be refined into an exact endorsement.
        $this->postJson('/api/reports/cash-box/physical-pair', ['receipt_id' => $receipt, 'payment_id' => $cashPayment, 'confirmed' => true])->assertOk();
        $this->assertEquals(0, $this->getJson('/api/reports/cash-box'.$query)->assertOk()->json('data.physical.net'));
        $this->assertDatabaseCount('cash_movements', 4);
    }

    public function test_supplier_payment_methods_do_not_reduce_physical_cash_unless_paid_in_cash(): void
    {
        $organization = $this->signIn();
        $date = now()->toDateString();
        $make = function (string $number, string $direction, string $method, int $amount, ?string $status = null) use ($organization, $date): int {
            return DB::table('cash_movements')->insertGetId([
                'organization_id' => $organization->id, 'number' => $number,
                'direction' => $direction, 'status' => 'posted',
                'category' => $direction === 'incoming' ? 'customer_receipt' : 'supplier_payment',
                'amount' => $amount, 'currency' => 'ILS', 'method' => $method, 'movement_date' => $date,
                'check_status' => $status, 'created_at' => now(), 'updated_at' => now(),
            ]);
        };
        $make('CASH-IN', 'incoming', 'cash', 10000);
        $make('CASH-OUT', 'outgoing', 'cash', 1000);
        $make('OTHER-OUT', 'outgoing', 'other', 2000);
        $make('CHECK-OUT', 'outgoing', 'check', 3000, 'cleared');
        $make('PENDING-OUT', 'outgoing', 'check', 4000, 'pending');
        $make('RETURNED-OUT', 'outgoing', 'check', 5000, 'bounced');
        $path = '/api/reports/cash-box?from='.$date.'&to='.$date;
        $physical = $this->getJson($path)->assertOk()->json('data.physical');
        $this->assertEquals(10000, $physical['incoming']);
        $this->assertEquals(1000, $physical['outgoing']);
        $this->assertEquals(9000, $physical['net']);
        $summary = $this->getJson($path)->assertOk()->json('data');
        $this->assertEquals(10000, $summary['incoming']);
        $this->assertEquals(10000, $summary['outgoing']);
        $this->assertEquals(0, $summary['net']);
        $audit = $this->getJson('/api/reports/cash-box/audit?from='.$date.'&to='.$date)->assertOk()->json('data');
        $this->assertEquals(0, $audit['net']);
        $this->assertEquals(0, $audit['monthly_difference']);
        $review = $this->getJson('/api/reports/cash-box/review?from='.$date.'&to='.$date)->assertOk()->json('data.statement');
        $this->assertEquals(5, $review['total']);
        $this->assertEquals(0, $review['data'][4]['running_balance']);

        $receipt = $make('LEGACY-RECEIPT', 'incoming', 'other', 700);
        $payment = $make('LEGACY-PAYMENT', 'outgoing', 'cash', 700);
        $this->assertEquals(8300, $this->getJson($path)->assertOk()->json('data.physical.net'));
        $this->postJson('/api/reports/cash-box/physical-pair', [
            'receipt_id' => $receipt, 'payment_id' => $payment, 'confirmed' => true,
        ])->assertOk();
        $physical = $this->getJson($path)->assertOk()->json('data.physical');
        $this->assertEquals(9000, $physical['net']);
        $this->assertEquals(700, $physical['excluded_cash_out']);
        $this->assertDatabaseHas('cash_movements', ['id' => $payment, 'method' => 'cash', 'amount' => 700]);
        $this->postJson('/api/reports/cash-box/physical/'.$receipt, [
            'destination' => 'unclassified', 'confirmed' => true,
        ])->assertOk();
        $this->assertEquals(8300, $this->getJson($path)->assertOk()->json('data.physical.net'));
    }

    public function test_savings_group_actual_contributions_and_payouts_affect_cash_not_profit(): void
    {
        $organization = $this->signIn();
        $date = now()->toDateString();
        $group = $this->postJson('/api/finance/savings-groups', [
            'name' => 'Factory savings', 'starts_on' => $date, 'ends_on' => $date,
            'installment' => 5000, 'installments' => 6, 'expected_payout' => 30000,
        ])->assertOk()->json('data.id');
        $payload = ['group_id' => $group, 'kind' => 'contribution', 'amount' => 5000,
            'occurred_on' => $date, 'method' => 'cash', 'confirmed' => true];
        $first = $this->postJson('/api/finance/savings-groups/entries', $payload)->assertOk()->json('data.id');
        $this->postJson('/api/finance/savings-groups/entries', $payload)->assertUnprocessable();
        $this->postJson('/api/finance/savings-groups/entries', [...$payload, 'reference' => 'second'])->assertOk();
        $this->assertDatabaseHas('ledger_entries', ['organization_id' => $organization->id, 'source_type' => 'savings_group', 'source_id' => $first, 'event' => 'posted']);
        $query = '?from='.$date.'&to='.$date;
        $audit = $this->getJson('/api/reports/cash-box/audit'.$query)->assertOk()->json('data');
        $this->assertEquals(-10000, $audit['net']);
        $this->assertEquals(0, $audit['monthly_difference']);
        $this->assertEquals(10000, $audit['months'][0]['savings_out']);
        $review = $this->getJson('/api/reports/cash-box/review'.$query)->assertOk()->json('data.statement');
        $this->assertEquals(2, $review['total']);
        $this->assertEquals(-10000, $review['data'][1]['running_balance']);
        $groupData = $this->getJson('/api/finance/savings-groups')->assertOk()->json('data.groups.0');
        $this->assertEquals(10000, $groupData['paid']);
        $this->assertEquals(20000, $groupData['remaining']);
        $this->postJson('/api/finance/savings-groups/entries', [...$payload, 'kind' => 'payout', 'amount' => 30000])->assertOk();
        $this->assertEquals(20000, $this->getJson('/api/reports/cash-box/audit'.$query)->assertOk()->json('data.net'));
        $this->assertEquals(-20000, $this->getJson('/api/finance/savings-groups')->assertOk()->json('data.groups.0.position'));
        $this->deleteJson('/api/finance/savings-groups/entries/'.$first)->assertOk();
        $this->assertEquals(25000, $this->getJson('/api/reports/cash-box/audit'.$query)->assertOk()->json('data.net'));
        $this->assertDatabaseHas('finance_savings_entries', ['id' => $first, 'voided_by' => auth()->id()]);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseMissing('ledger_lines', ['account_code' => '5100']);
        $this->assertDatabaseMissing('ledger_lines', ['account_code' => '4100']);
    }

    public function test_overview_keeps_partial_profit_separate_from_period_totals(): void
    {
        $this->signIn();
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 0, 'tax_rate' => 0]);
        $this->sale($product, 'S-1', 'issued', '2026-04-05', 100, 10, 0);
        $this->sale($product, 'S-2', 'issued', '2026-05-05', 100, 10, 12);
        $this->getJson('/api/reports/overview?from=2026-04-01&to=2026-05-31')->assertOk()
            ->assertJsonPath('data.period.net_profit.value', null)
            ->assertJsonPath('data.profit_preview.kind', 'partial')
            ->assertJsonPath('data.profit_preview.complete', 1)
            ->assertJsonPath('data.profit_preview.total', 2)
            ->assertJsonPath('data.profit_preview.net', -20);
        $this->getJson('/api/reports/overview?from=2026-04-01&to=2026-04-30')->assertOk()
            ->assertJsonPath('data.profit_preview', null);
    }

    public function test_report_cost_correction_is_audited_and_shared_by_reports_without_editing_invoice(): void
    {
        $organization = $this->signIn();
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 0, 'tax_rate' => 0]);
        $this->sale($product, 'C-1', 'issued', '2026-05-05', 100, 10, 0);
        $range = '?from=2026-05-01&to=2026-05-31';
        $gap = $this->getJson('/api/reports/income-statement'.$range)->assertOk()->json('data.estimate.items.0');
        $payload = [
            'from' => '2026-05-01', 'to' => '2026-05-31', 'currency' => 'ILS',
            'reference' => $gap['reference'], 'fingerprint' => $gap['fingerprint'],
            'unit_cost' => '4.25', 'reason' => 'Verified materials purchase record', 'expected_id' => null,
        ];
        $this->postJson('/api/reports/cost-corrections', [...$payload, 'fingerprint' => str_repeat('a', 64)])->assertUnprocessable();
        $this->postJson('/api/reports/cost-corrections', $payload)->assertCreated();
        $this->postJson('/api/reports/cost-corrections', $payload)->assertUnprocessable();
        $report = $this->getJson('/api/reports/income-statement'.$range)->assertOk()
            ->assertJsonPath('data.notes.cost_sources.correction', 42.5)
            ->assertJsonPath('data.totals.net_profit', 57.5)
            ->assertJsonPath('data.estimate', null)
            ->assertJsonPath('data.profit_preview', null)
            ->assertJsonPath('data.cost_corrections.0.reason', $payload['reason'])->json('data');
        $this->getJson('/api/reports/overview'.$range)->assertOk()->assertJsonPath('data.period.net_profit.value', 57.5);
        $this->getJson('/api/reports/profitability'.$range)->assertOk()->assertJsonPath('data.rows.0.profit', 57.5);
        $this->assertDatabaseHas('financial_document_lines', ['organization_id' => $organization->id, 'product_id' => $product->id, 'cost_price_snapshot' => 0]);
        $this->postJson('/api/reports/cost-corrections', [...$payload, 'unit_cost' => null, 'expected_id' => $report['cost_corrections'][0]['id'], 'reason' => 'New evidence requires review'])->assertCreated();
        $this->getJson('/api/reports/income-statement'.$range)->assertOk()
            ->assertJsonPath('data.totals.net_profit', null)
            ->assertJsonCount(2, 'data.cost_corrections');
    }

    public function test_cost_suggestions_distinguish_recipe_history_and_incompatible_units(): void
    {
        $this->signIn();
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 0, 'tax_rate' => 0]);
        $raw = Product::create(['type' => ProductType::RawMaterial, 'name' => 'Resin', 'unit' => 'kg', 'unit_price' => 10, 'cost_price' => 8, 'tax_rate' => 0]);
        $recipe = ProductionRecipe::create(['product_id' => $product->id, 'version' => 1, 'is_active' => true]);
        $part = ProductionRecipeComponent::create(['production_recipe_id' => $recipe->id, 'name' => 'Resin', 'position' => 1]);
        ProductionRecipeOption::create(['production_recipe_component_id' => $part->id, 'raw_material_id' => $raw->id, 'quantity_per_unit' => '0.25', 'is_default' => true, 'position' => 1]);
        $this->sale($product, 'S-1', 'issued', '2026-05-05', 100, 10, 0);
        FinancialDocumentLine::query()->where('product_id', $product->id)->update(['unit_snapshot' => 'قطعة']);
        $this->sale($raw, 'S-2', 'issued', '2026-04-01', 100, 10, 5);
        $this->sale($raw, 'S-3', 'issued', '2026-05-05', 100, 10, 0);
        $this->sale($raw, 'S-4', 'issued', '2026-06-01', 100, 10, 9);
        FinancialDocumentLine::query()->where('product_id', $raw->id)->update(['unit_snapshot' => 'kg']);
        $this->sale($product, 'S-5', 'issued', '2026-05-10', 100, 10, 0);
        FinancialDocumentLine::query()->latest('id')->firstOrFail()->update(['unit_snapshot' => 'box']);
        $report = $this->getJson('/api/reports/income-statement?from=2026-05-01&to=2026-05-31')->assertOk()
            ->assertJsonPath('data.totals.net_profit', null)->json('data');
        $items = collect($report['estimate']['items'])->keyBy('number');
        $this->assertSame('recipe', $items['S-1']['source']);
        $this->assertEquals(2, $items['S-1']['price']);
        $this->assertSame('S-2', $items['S-3']['source_invoice']);
        $this->assertEquals(5, $items['S-3']['price']);
        $this->assertSame('unit_mismatch', $items['S-5']['source']);
        $this->assertNull($items['S-5']['price']);
    }

    public function test_legacy_profit_does_not_assume_missing_or_future_material_costs(): void
    {
        $organization = $this->signIn();
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 6, 'tax_rate' => 0]);
        ProductionCostPeriod::create([
            'product_id' => $product->id, 'period' => '2026-06-01', 'quantity_produced' => '100',
            'material_unit_cost' => '4', 'overhead_unit_cost' => '2', 'unit_cost' => '6', 'wages_pool' => '0', 'expenses_pool' => '0',
        ]);
        $this->sale($product, 'S-1', 'issued', '2026-05-10', 100, 10, 6);
        $range = '?from=2026-05-01&to=2026-05-31';
        $this->getJson('/api/reports/income-statement'.$range)->assertOk()
            ->assertJsonPath('data.totals.cost_of_goods', 60)
            ->assertJsonPath('data.notes.cost_sources.factory_snapshot', 60)
            ->assertJsonPath('data.totals.gross_profit', 40);
        // A second line with unknown cost in the same product/month must not be masked by the first line's positive cost.
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $this->sale($product, 'S-2', 'issued', '2026-05-31', 100, 10, 0);
        $this->getJson('/api/reports/income-statement'.$range)->assertOk()
            ->assertJsonPath('data.totals.revenue', 200)
            ->assertJsonPath('data.totals.cost_of_goods', null)
            ->assertJsonPath('data.totals.gross_profit', null)
            ->assertJsonPath('data.totals.net_profit', null)
            ->assertJsonPath('data.notes.lines_without_cost', 1)
            ->assertJsonPath('data.estimate.before_missing_costs', 140)
            ->assertJsonPath('data.estimate.items.0.number', 'S-2')
            ->assertJsonPath('data.estimate.items.0.quantity', 10)
            ->assertJsonPath('data.estimate.items.0.price', 4)
            ->assertJsonPath('data.estimate.items.0.material_period', '2026-06');
        $this->getJson('/api/reports/profitability'.$range)->assertOk()
            ->assertJsonPath('data.rows.0.profit', null)
            ->assertJsonPath('data.rows.0.margin', null)
            ->assertJsonPath('data.totals.quantity', null)
            ->assertJsonPath('data.totals.profit', null);
        $this->getJson('/api/reports/overview'.$range)->assertOk()
            ->assertJsonPath('data.period.revenue.value', 200)
            ->assertJsonPath('data.lines_without_cost', 1)
            ->assertJsonPath('data.profit_preview.kind', 'estimate')
            ->assertJsonPath('data.profit_preview.net', 100)
            ->assertJsonPath('data.profit_preview.gross', 100)
            ->assertJsonPath('data.period.net_profit.value', null);
        $this->getJson('/api/reports/comparison'.$range)->assertOk()
            ->assertJsonFragment(['key' => 'net_profit', 'value' => null, 'previous' => 0]);
    }

    public function test_legacy_reports_refuse_mixed_currency_and_exclude_draft_and_other_tenant(): void
    {
        $organization = $this->signIn();
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'piece', 'unit_price' => 10, 'cost_price' => 6, 'tax_rate' => 0]);
        $this->sale($product, 'S-1', 'issued', '2026-05-10', 100, 10, 6);
        $this->sale($product, 'S-2', 'draft', '2026-05-11', 999, 10, 6);
        DB::table('financial_documents')->where('organization_id', $organization->id)->where('number', 'S-2')->update(['currency' => 'USD']);
        $other = Organization::create(['name' => 'Separate synthetic organization']);
        DB::table('cash_movements')->insert(['organization_id' => $other->id, 'number' => 'Other', 'direction' => 'incoming', 'status' => 'posted', 'category' => 'customer_receipt', 'amount' => 100, 'currency' => 'USD', 'movement_date' => '2026-05-11', 'method' => 'cash', 'created_at' => now(), 'updated_at' => now()]);
        $range = '?from=2026-05-01&to=2026-05-31';
        $this->getJson('/api/reports/income-statement'.$range)->assertOk()->assertJsonPath('data.totals.revenue', 100);
        DB::table('cash_movements')->insert(['organization_id' => $organization->id, 'number' => 'Own foreign', 'direction' => 'outgoing', 'status' => 'posted', 'category' => 'rent', 'amount' => 100, 'currency' => 'USD', 'movement_date' => '2026-04-01', 'method' => 'cash', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['income-statement', 'profitability', 'overview', 'comparison', 'aging'] as $report) {
            $this->getJson('/api/reports/'.$report.$range)->assertUnprocessable()
                ->assertJsonPath('error_codes.currency.0', 'legacy_report_currency_unavailable');
        }
        $this->assertDatabaseHas('cash_movements', ['organization_id' => $organization->id, 'number' => 'Own foreign', 'currency' => 'USD', 'amount' => 100]);
    }

    public function test_legacy_expenses_exclude_uncleared_cheques_and_reversals(): void
    {
        $organization = $this->signIn();
        $common = ['organization_id' => $organization->id, 'direction' => 'outgoing', 'status' => 'posted', 'category' => 'rent', 'amount' => 100, 'currency' => 'ILS', 'movement_date' => '2026-05-20', 'created_at' => now(), 'updated_at' => now()];
        $original = DB::table('cash_movements')->insertGetId([...$common, 'number' => 'Reversed', 'status' => 'reversed', 'method' => 'cash']);
        DB::table('cash_movements')->insert([...$common, 'number' => 'Reversal', 'method' => 'cash', 'reversal_of_id' => $original]);
        foreach (['pending', 'bounced', 'cleared'] as $status) {
            DB::table('cash_movements')->insert([...$common, 'number' => $status, 'method' => 'check', 'check_status' => $status]);
        }
        $this->getJson('/api/reports/income-statement?from=2026-05-01&to=2026-05-31')->assertOk()->assertJsonPath('data.totals.expenses_total', 100);
    }

    public function test_combined_management_reports_require_every_source_permission(): void
    {
        $organization = $this->signIn();
        $limited = User::factory()->create();
        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'Synthetic finance without staff', 'base_role' => 'employee', 'is_custom' => true,
            'permissions' => json_encode(['reports.view', 'finance.sales.view', 'finance.purchases.view', 'finance.cash.view', 'inventory.view'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $organization->users()->attach($limited->id, ['role' => 'employee', 'workspace_role_id' => $role]);
        $this->actingAs($limited)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        foreach (['income-statement', 'profitability', 'overview', 'comparison'] as $report) {
            $this->getJson('/api/reports/'.$report.'?from=2026-05-01&to=2026-05-31')->assertForbidden();
        }
        $this->getJson('/api/reports/aging?side=customer')->assertOk();
    }

    private function sale(Product $product, string $number, string $status, string $date, float $revenue, float $quantity, float $snapshot, ?int $partyId = null): void
    {
        $document = FinancialDocument::create([
            'party_id' => $partyId, 'kind' => 'sale_invoice', 'number' => $number, 'status' => $status, 'issue_date' => $date,
            'currency' => 'ILS', 'total' => (string) $revenue, 'paid_total' => '0', 'balance_due' => (string) $revenue, 'credit_total' => '0',
        ]);

        FinancialDocumentLine::create([
            'financial_document_id' => $document->id, 'product_id' => $product->id, 'description' => 'Bottle',
            'quantity' => (string) $quantity, 'unit_price' => (string) ($revenue / $quantity),
            'line_subtotal' => (string) $revenue, 'line_discount' => '0', 'cost_price_snapshot' => (string) $snapshot,
        ]);
    }

    private function signIn(): Organization
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Reports workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $this->actingAs($user)->withSession([
            OrganizationAccess::SESSION_KEY => $organization->id,
        ]);

        return $organization;
    }
}
