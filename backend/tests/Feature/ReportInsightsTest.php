<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Enums\ProductType;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportInsightsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $this->organization = Organization::create(['name' => 'Insights workspace']);
        $this->organization->users()->attach($user->id, ['role' => 'owner']);
        app(TenantContext::class)->set($this->organization, OrganizationRole::Owner);

        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);

        $this->product = Product::create(['type' => ProductType::RawMaterial, 'name' => 'Resin', 'unit' => 'kg', 'unit_price' => 10, 'cost_price' => 10, 'tax_rate' => 0]);
    }

    public function test_the_comparison_sets_the_period_against_the_one_before_and_names_what_moved(): void
    {
        $customer = $this->party('Mover');

        $this->document('sale_invoice', 'S-1', '2026-04-10', 400, 40, $customer);
        $this->document('sale_invoice', 'S-2', '2026-05-10', 1000, 100, $customer);

        $data = $this->getJson('/api/reports/comparison?from=2026-05-01&to=2026-05-31')->assertOk()->json('data');
        $revenue = collect($data['metrics'])->firstWhere('key', 'revenue');

        $this->assertEquals(1000, $revenue['value']);
        $this->assertEquals(400, $revenue['previous']);
        $this->assertSame('Mover', $data['customers']['up'][0]['name']);
        $this->assertEquals(600, $data['customers']['up'][0]['change']);
        $this->assertSame([], $data['customers']['down']);
    }

    public function test_purchase_prices_show_how_much_more_the_same_material_cost(): void
    {
        $supplier = $this->party('Supplier A');

        $this->document('purchase_invoice', 'P-1', '2026-04-10', 1000, 100, $supplier);
        $this->document('purchase_invoice', 'P-2', '2026-05-10', 1200, 100, $supplier);

        $data = $this->getJson('/api/reports/purchase-prices?from=2026-05-01&to=2026-05-31')->assertOk()->json('data');

        $this->assertSame('Resin', $data['rows'][0]['name']);
        $this->assertEquals(12, $data['rows'][0]['price']);
        $this->assertEquals(10, $data['rows'][0]['previous_price']);
        $this->assertEquals(20, $data['rows'][0]['change_percent']);
        $this->assertEquals(200, $data['rows'][0]['impact']);
        $this->assertEquals(200, $data['totals']['rise']);
    }

    public function test_suppliers_show_their_share_and_whether_their_prices_moved(): void
    {
        $a = $this->party('Supplier A');
        $b = $this->party('Supplier B');

        $this->document('purchase_invoice', 'P-1', '2026-04-10', 1000, 100, $a);
        $this->document('purchase_invoice', 'P-2', '2026-05-10', 1200, 100, $a);
        $this->document('purchase_invoice', 'P-3', '2026-05-12', 800, 80, $b);

        $data = $this->getJson('/api/reports/suppliers?from=2026-05-01&to=2026-05-31')->assertOk()->json('data');

        $this->assertSame('Supplier A', $data['rows'][0]['name']);
        $this->assertEquals(60.0, $data['rows'][0]['share']);
        $this->assertEquals(20.0, $data['rows'][0]['price_change_percent']);
        $this->assertNull($data['rows'][1]['price_change_percent']);
        $this->assertEquals(2000, $data['totals']['purchases']);
    }

    public function test_purchase_reports_separate_currencies_and_only_compare_recorded_matching_units(): void
    {
        $supplier = $this->party('Synthetic supplier');
        $this->document('purchase_invoice', 'P-OLD', '2026-04-10', 1000, 100, $supplier);
        $this->document('purchase_invoice', 'P-END', '2026-05-31', 1200, 100, $supplier, balanceDue: 500, discount: 100);
        $this->document('purchase_invoice', 'P-USD-OLD', '2026-04-10', 400, 10, $supplier, currency: 'USD', unit: 'box');
        $this->document('purchase_invoice', 'P-USD-NEW', '2026-05-31', 500, 10, $supplier, currency: 'USD', unit: 'kg');
        $this->document('purchase_invoice', 'P-DRAFT', '2026-05-10', 9000, 10, $supplier, status: 'draft');
        $this->document('sale_invoice', 'S-1', '2026-05-10', 9000, 10, $supplier);
        $knownProduct = $this->product;
        $this->product = Product::create(['type' => ProductType::RawMaterial, 'name' => 'Unknown unit', 'unit' => 'kg', 'unit_price' => 10, 'cost_price' => 10, 'tax_rate' => 0]);
        $this->document('purchase_invoice', 'P-UNKNOWN', '2026-05-10', 100, 5, $supplier, unit: null);
        $this->product = Product::create(['type' => ProductType::RawMaterial, 'name' => 'Mixed units', 'unit' => 'kg', 'unit_price' => 10, 'cost_price' => 10, 'tax_rate' => 0]);
        $this->document('purchase_invoice', 'P-MIX-A', '2026-05-10', 100, 5, $supplier);
        $this->document('purchase_invoice', 'P-MIX-B', '2026-05-11', 100, 5, $supplier, unit: 'box');
        $this->product = Product::create(['type' => ProductType::RawMaterial, 'name' => 'Estimated', 'unit' => 'kg', 'unit_price' => 10, 'cost_price' => 10, 'tax_rate' => 0]);
        $this->document('purchase_invoice', 'P-EST', '2026-05-10', 100, 5, $supplier, priceStatus: 'estimated');

        $foreign = Organization::create(['name' => 'Foreign factory']);
        DB::table('financial_documents')->insert([
            'organization_id' => $foreign->id, 'number' => 'FOREIGN-EUR', 'kind' => 'purchase_invoice',
            'status' => 'issued', 'issue_date' => '2026-05-31', 'currency' => 'EUR', 'total' => 9876,
            'paid_total' => 0, 'balance_due' => 9876, 'credit_total' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $range = '?from=2026-05-01&to=2026-05-31';
        $data = $this->getJson('/api/reports/purchase-prices'.$range)->assertOk()->json('data');
        $this->assertSame('ILS', $data['currency']);
        $this->assertSame(['ILS', 'USD'], $data['available_currencies']);
        $rows = collect($data['rows'])->keyBy('name');
        $this->assertEquals($knownProduct->id, $rows['Resin']['id']);
        $this->assertEquals(12, $rows['Resin']['price']);
        $this->assertEquals(12, $rows['Resin']['last_price']);
        $this->assertEquals(200, $rows['Resin']['impact']);
        $this->assertSame('kg', $rows['Resin']['unit']);
        foreach (['Unknown unit', 'Mixed units', 'Estimated'] as $name) {
            $this->assertNull($rows[$name]['price']);
            $this->assertNull($rows[$name]['quantity']);
            $this->assertNull($rows[$name]['impact']);
        }
        $this->assertSame(1, $data['totals']['compared_products']);
        $this->assertSame(4, $data['totals']['linked_products']);
        $this->assertEquals(200, $data['totals']['rise']);
        $usd = $this->getJson('/api/reports/purchase-prices'.$range.'&currency=USD')->assertOk()->json('data');
        $this->assertEquals(50, $usd['rows'][0]['price']);
        $this->assertNull($usd['rows'][0]['previous_price']);
        $this->assertNull($usd['totals']['rise']);

        $suppliers = $this->getJson('/api/reports/suppliers'.$range)->assertOk()->json('data');
        $this->assertEquals(1600, $suppliers['totals']['purchases']);
        $this->assertEquals(1000 + 500 + 400, $suppliers['totals']['we_owe']);
        $this->assertEquals(20, $suppliers['rows'][0]['price_change_percent']);
        $this->assertSame(1, $suppliers['rows'][0]['compared_products']);
        $usdSuppliers = $this->getJson('/api/reports/suppliers'.$range.'&currency=USD')->assertOk()->json('data');
        $this->assertEquals(500, $usdSuppliers['totals']['purchases']);
        $this->assertEquals(900, $usdSuppliers['totals']['we_owe']);
        $this->assertNull($usdSuppliers['rows'][0]['price_change_percent']);
        $this->getJson('/api/reports/suppliers'.$range.'&currency=bad')->assertUnprocessable();
    }

    public function test_purchase_reports_require_purchase_source_permission(): void
    {
        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $this->organization->id, 'name' => 'Reports only', 'base_role' => 'employee', 'is_custom' => true,
            'permissions' => json_encode(['reports.view'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $reader = User::factory()->create();
        $this->organization->users()->attach($reader->id, ['role' => 'employee', 'workspace_role_id' => $role]);
        $this->actingAs($reader)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);
        $this->getJson('/api/reports/purchase-prices')->assertForbidden();
        $this->getJson('/api/reports/suppliers')->assertForbidden();
    }

    public function test_studio_uses_the_same_currency_and_unit_evidence_as_purchase_and_discount_reports(): void
    {
        $supplier = $this->party('Studio supplier');
        $this->document('purchase_invoice', 'P-PREV', '2026-05-30', 100, 10, $supplier);
        $this->document('purchase_invoice', 'P-CUR', '2026-05-31', 150, 10, $supplier, balanceDue: 90);
        $this->document('purchase_invoice', 'P-USD', '2026-05-31', 500, 10, $supplier, currency: 'USD');
        $this->document('sale_invoice', 'S-PREV', '2026-05-30', 100, 10, $supplier);
        $this->document('sale_invoice', 'S-CUR', '2026-05-31', 200, 10, $supplier, discount: 20);
        $this->document('sale_invoice', 'S-USD', '2026-05-31', 600, 10, $supplier, currency: 'USD');
        $this->document('sale_invoice', 'S-DRAFT', '2026-05-31', 9000, 10, $supplier, status: 'draft');

        $period = ['date_from' => '2026-05-31', 'date_to' => '2026-05-31', 'currency' => 'ILS'];
        $api = '/api/report-studio';
        $prices = $this->postJson($api.'/run', $period + ['feature' => 'purchase-price-variance'])
            ->assertOk()->assertJsonPath('data.meta.currency', 'ILS')->json('data.rows.0');
        $this->assertEquals(10, $prices['previous_price']);
        $this->assertEquals(15, $prices['current_price']);
        $this->assertEquals(50, $prices['price_impact']);
        $this->assertSame('kg', $prices['unit']);

        $suppliers = $this->postJson($api.'/run', $period + ['feature' => 'supplier-performance'])
            ->assertOk()->assertJsonPath('data.meta.delivery_quality', 'not_measured_by_invoice_activity')->json('data.rows.0');
        $this->assertEquals(150, $suppliers['purchases']);
        $this->assertEquals(90 + 100, $suppliers['outstanding']);
        $comparison = $this->postJson($api.'/run', $period + ['feature' => 'period-comparison'])->assertOk()->json('data');
        $this->assertSame('2026-05-30', $comparison['meta']['previous_from']);
        $this->assertEquals(200, $comparison['rows'][0]['sales']);
        $this->assertEquals(100, $comparison['rows'][1]['sales']);
        $this->postJson($api.'/run', array_replace($period, ['feature' => 'period-comparison', 'currency' => 'USD']))
            ->assertOk()->assertJsonPath('data.meta.currency', 'USD')->assertJsonPath('data.rows.0.sales', 600);

        $discounts = $this->postJson($api.'/run', $period + ['feature' => 'discount-analysis'])->assertOk()->json('data.rows.0');
        $this->assertEquals(20, $discounts['discounts']);
        $this->assertArrayNotHasKey('gross_profit', $discounts);
        $this->postJson($api.'/drill-down', $period + ['feature' => 'purchase-price-variance'])
            ->assertUnprocessable()->assertJsonValidationErrors('feature');

        $this->postJson($api.'/snapshots', [
            'name' => 'Supplier snapshot', 'as_of_date' => '2026-05-31',
            'definition' => $period + ['feature' => 'period-comparison'], 'payload' => $comparison,
        ])->assertCreated();

        $reader = User::factory()->create();
        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $this->organization->id, 'name' => 'Studio read without finance', 'base_role' => 'employee', 'is_custom' => true,
            'permissions' => json_encode(['reports.view', 'reports.studio.view', 'reports.studio.run', 'reports.studio.drill_down'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->organization->users()->attach($reader->id, ['role' => 'employee', 'workspace_role_id' => $role]);
        $this->actingAs($reader)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);
        foreach (['period-comparison', 'purchase-price-variance', 'supplier-performance', 'discount-analysis', 'audit-report', 'stock-valuation'] as $feature) {
            $this->postJson($api.'/run', $period + ['feature' => $feature])->assertForbidden();
        }
        $this->getJson($api)->assertOk()->assertJsonCount(0, 'snapshots');
    }

    public function test_payment_behavior_counts_the_days_a_customer_took_to_pay(): void
    {
        $customer = $this->party('Slow payer');
        $invoice = $this->document('sale_invoice', 'S-1', '2026-05-01', 1000, 100, $customer, balanceDue: 400);

        $movementId = DB::table('cash_movements')->insertGetId([
            'organization_id' => $this->organization->id, 'number' => 'RCV-1', 'direction' => 'incoming', 'status' => 'posted', 'category' => 'customer_receipt',
            'amount' => '600', 'currency' => 'ILS', 'movement_date' => '2026-05-21', 'method' => 'cash', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cash_allocations')->insert([
            'organization_id' => $this->organization->id, 'cash_movement_id' => $movementId, 'financial_document_id' => $invoice->id,
            'amount' => '600', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $data = $this->getJson('/api/reports/payment-behavior?from=2026-05-01&to=2026-05-31')->assertOk()->json('data');

        $this->assertSame('Slow payer', $data['rows'][0]['name']);
        $this->assertEquals(20.0, $data['rows'][0]['average_days']);
        $this->assertEquals(100.0, $data['rows'][0]['within_30_percent']);
        $this->assertEquals(400, $data['rows'][0]['unpaid']);
        $this->assertEquals(20.0, $data['totals']['average_days']);
    }

    public function test_month_end_forecast_uses_february_end_and_does_not_drift_in_march(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 30));
        DB::table('recurring_expenses')->insert([
            'organization_id' => $this->organization->id, 'title' => 'Rent', 'amount' => 50,
            'currency' => 'ILS', 'frequency' => 'monthly', 'next_due_on' => '2026-01-31', 'active' => true,
        ]);
        $this->getJson('/api/reports/cash-forecast?weeks=10')->assertOk()
            ->assertJsonPath('data.daily.2026-02-28', -100)
            ->assertJsonPath('data.daily.2026-03-31', -150);
        DB::table('recurring_expenses')->where('organization_id', $this->organization->id)->update(['currency' => 'USD']);
        $this->getJson('/api/reports/cash-forecast?weeks=10')->assertUnprocessable();
        $this->travelBack();
    }

    public function test_the_cash_forecast_puts_known_items_on_their_week_and_reports_what_has_no_date(): void
    {
        $customer = $this->party('Customer');
        $supplier = $this->party('Supplier');
        $today = now()->startOfDay();

        $this->document('purchase_invoice', 'P-1', $today->toDateString(), 500, 50, $supplier, balanceDue: 500, dueDate: $today->copy()->addDays(3)->toDateString());
        $this->document('sale_invoice', 'S-1', $today->toDateString(), 700, 70, $customer, balanceDue: 700);

        DB::table('cash_movements')->insert([
            'organization_id' => $this->organization->id, 'number' => 'RCV-9', 'direction' => 'incoming', 'status' => 'posted', 'category' => 'customer_receipt',
            'amount' => '300', 'currency' => 'ILS', 'movement_date' => $today->toDateString(), 'method' => 'check', 'check_number' => '1234',
            'check_due_date' => $today->copy()->addDays(10)->toDateString(), 'check_status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $data = $this->getJson('/api/reports/cash-forecast?weeks=4')->assertOk()->json('data');

        $this->assertEquals(500, $data['required_opening']);
        $this->assertSame($today->copy()->addDays(3)->toDateString(), $data['lowest_date']);
        $this->assertEquals(500, $data['weeks'][0]['out']);
        $this->assertEquals(300, $data['weeks'][1]['in']);
        $this->assertEquals(-200, $data['totals']['net']);
        $this->assertEquals(700, $data['unscheduled']['receivables']);
    }

    public function test_discounts_add_what_was_given_on_invoices_and_after_the_sale(): void
    {
        $customer = $this->party('Discounted');

        $this->document('sale_invoice', 'S-1', '2026-05-10', 900, 100, $customer, discount: 100);

        DB::table('party_adjustments')->insert([
            'organization_id' => $this->organization->id, 'party_id' => $customer, 'number' => 'ADJ-1', 'side' => 'customer', 'direction' => 'we_owe',
            'amount' => '50', 'currency' => 'ILS', 'adjustment_date' => '2026-05-12', 'reason' => 'agreed', 'status' => 'posted',
            'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $data = $this->getJson('/api/reports/discounts?from=2026-05-01&to=2026-05-31')->assertOk()->json('data');

        $this->assertEquals(1000, $data['totals']['gross']);
        $this->assertEquals(100, $data['totals']['on_invoices']);
        $this->assertEquals(50, $data['totals']['after_sale']);
        $this->assertEquals(15.0, $data['totals']['percent']);
        $this->assertSame('Discounted', $data['customers'][0]['name']);
        $this->assertEquals(150, $data['customers'][0]['discount']);
    }

    private function party(string $name): int
    {
        return DB::table('parties')->insertGetId(['organization_id' => $this->organization->id, 'type' => 'company', 'company_name' => $name, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function document(string $kind, string $number, string $date, float $net, float $quantity, int $partyId, ?float $balanceDue = null, ?string $dueDate = null, float $discount = 0, string $currency = 'ILS', ?string $unit = 'kg', string $priceStatus = 'final', string $status = 'issued'): FinancialDocument
    {
        $document = FinancialDocument::create([
            'party_id' => $partyId, 'kind' => $kind, 'number' => $number, 'status' => $status, 'issue_date' => $date, 'due_date' => $dueDate,
            'currency' => $currency, 'total' => (string) $net, 'paid_total' => '0', 'balance_due' => (string) ($balanceDue ?? $net), 'credit_total' => '0',
        ]);

        $gross = $net + $discount;

        FinancialDocumentLine::create([
            'financial_document_id' => $document->id, 'product_id' => $this->product->id, 'description' => $this->product->name, 'unit_snapshot' => $unit, 'price_status' => $priceStatus,
            'quantity' => (string) $quantity, 'unit_price' => (string) ($gross / $quantity),
            'line_subtotal' => (string) $gross, 'line_discount' => (string) $discount,
        ]);

        return $document;
    }
}
