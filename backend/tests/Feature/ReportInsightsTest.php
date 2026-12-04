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

    private function document(string $kind, string $number, string $date, float $net, float $quantity, int $partyId, ?float $balanceDue = null, ?string $dueDate = null, float $discount = 0): FinancialDocument
    {
        $document = FinancialDocument::create([
            'party_id' => $partyId, 'kind' => $kind, 'number' => $number, 'status' => 'issued', 'issue_date' => $date, 'due_date' => $dueDate,
            'currency' => 'ILS', 'total' => (string) $net, 'paid_total' => '0', 'balance_due' => (string) ($balanceDue ?? $net), 'credit_total' => '0',
        ]);

        $gross = $net + $discount;

        FinancialDocumentLine::create([
            'financial_document_id' => $document->id, 'product_id' => $this->product->id, 'description' => 'Resin',
            'quantity' => (string) $quantity, 'unit_price' => (string) ($gross / $quantity),
            'line_subtotal' => (string) $gross, 'line_discount' => (string) $discount,
        ]);

        return $document;
    }
}
