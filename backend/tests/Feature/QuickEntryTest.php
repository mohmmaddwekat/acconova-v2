<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QuickEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_with_discount_and_overpayment_settles_an_older_invoice(): void
    {
        $this->signIn();
        $customerId = $this->party('customer', 'Quick Customer');
        $productId = $this->product('Quick Product A');
        $olderId = $this->issuedInvoice($customerId, $productId, '500', '2026-01-10');

        $result = $this->postJson('/api/quick-entry', [
            'rows' => [[
                'type' => 'sale',
                'date' => '2026-01-20',
                'reference' => 'PAPER-77',
                'party_id' => $customerId,
                'lines' => [['product_id' => $productId, 'quantity' => '10', 'unit_price' => '100']],
                'discount_type' => 'percent',
                'discount_value' => '10',
                'payment' => ['amount' => '1200', 'method' => 'cash'],
            ]],
        ])->assertOk()->json('data.0');

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame('900.0000', $result['total']);
        $this->assertSame('1200.0000', $result['paid']);
        $this->assertSame('1200.0000', $result['allocated']);
        $this->assertSame('0.0000', $result['advance']);

        $this->assertDatabaseHas('financial_documents', [
            'id' => $result['document_id'],
            'status' => 'paid',
            'external_number' => 'PAPER-77',
        ]);
        $this->assertDatabaseHas('financial_documents', [
            'id' => $olderId,
            'status' => 'partially_paid',
            'balance_due' => '200.0000',
        ]);
    }

    public function test_same_day_rows_merge_and_a_failing_row_does_not_block_the_others(): void
    {
        $this->signIn();
        $customerId = $this->party('customer', 'Order Customer');
        $productId = $this->product('Quick Product B');
        $line = [['product_id' => $productId, 'quantity' => '1', 'unit_price' => '100']];

        $results = $this->postJson('/api/quick-entry', [
            'rows' => [
                ['type' => 'sale', 'date' => '2026-02-05', 'party_id' => $customerId, 'lines' => $line],
                ['type' => 'sale', 'date' => '2026-02-05', 'party_id' => $customerId, 'lines' => $line],
                ['type' => 'receipt', 'date' => '2026-02-06', 'party_id' => $customerId, 'payment' => ['amount' => '150', 'method' => 'cash']],
            ],
        ])->assertOk()->json('data');

        $this->assertTrue($results[0]['ok']);
        $this->assertTrue($results[1]['ok']);
        $this->assertTrue($results[1]['merged']);
        $this->assertSame('200.0000', $results[1]['total']);
        $this->assertTrue($results[2]['ok']);
        $this->assertSame('150.0000', $results[2]['allocated']);
        $this->assertSame('0.0000', $results[2]['advance']);
        $this->assertDatabaseHas('financial_documents', ['id' => $results[0]['document_id'], 'status' => 'superseded']);
        $this->assertDatabaseHas('financial_documents', ['id' => $results[1]['document_id'], 'status' => 'partially_paid', 'balance_due' => '50.0000']);
    }

    public function test_misc_sale_is_paid_in_cash_and_a_check_without_a_number_is_rejected(): void
    {
        $this->signIn();
        $supplierId = $this->party('supplier', 'Quick Supplier');
        $productId = $this->product('Quick Product C');

        $results = $this->postJson('/api/quick-entry', [
            'rows' => [
                ['type' => 'misc', 'date' => '2026-03-01', 'lines' => [['product_id' => $productId, 'quantity' => '3', 'unit_price' => '50']]],
                [
                    'type' => 'purchase',
                    'date' => '2026-03-02',
                    'party_id' => $supplierId,
                    'lines' => [['product_id' => $productId, 'quantity' => '2', 'unit_price' => '40']],
                    'payment' => ['amount' => '80', 'method' => 'check'],
                ],
            ],
        ])->assertOk()->json('data');

        $this->assertTrue($results[0]['ok']);
        $this->assertSame('150.0000', $results[0]['paid']);
        $this->assertDatabaseHas('financial_documents', ['id' => $results[0]['document_id'], 'status' => 'paid', 'is_misc_sale' => 1]);

        $this->assertFalse($results[1]['ok']);
        $this->assertDatabaseMissing('financial_documents', ['kind' => 'purchase_invoice', 'issue_date' => '2026-03-02 00:00:00']);
    }

    public function test_full_payment_flag_pays_the_exact_invoice_total_including_tax(): void
    {
        $this->signIn();
        $customerId = $this->party('customer', 'Full Pay Customer');
        $productId = (int) $this->postJson('/api/products', [
            'type' => 'product',
            'name' => 'Taxed Product',
            'sku' => null,
            'unit' => 'unit',
            'unit_price' => '10.0000',
            'cost_price' => '5.0000',
            'tax_rate' => '16',
        ])->assertCreated()->json('data.id');

        $result = $this->postJson('/api/quick-entry', [
            'rows' => [[
                'type' => 'sale',
                'date' => '2026-04-01',
                'party_id' => $customerId,
                'lines' => [['product_id' => $productId, 'quantity' => '3', 'unit_price' => '9.99']],
                'discount_type' => 'fixed',
                'discount_value' => '1',
                'payment' => ['full' => true, 'method' => 'cash'],
            ]],
        ])->assertOk()->json('data.0');

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame($result['total'], $result['paid']);
        $this->assertDatabaseHas('financial_documents', [
            'id' => $result['document_id'],
            'status' => 'paid',
            'balance_due' => '0.0000',
        ]);
    }

    public function test_a_second_invoice_on_the_same_day_is_merged_into_the_first_and_keeps_its_payment(): void
    {
        $this->signIn();
        $customerId = $this->party('customer', 'Twice A Day');
        $productA = $this->product('Merge Product A');
        $productB = $this->product('Merge Product B');

        $first = $this->postJson('/api/quick-entry', [
            'rows' => [[
                'type' => 'sale',
                'date' => '2026-05-01',
                'party_id' => $customerId,
                'lines' => [['product_id' => $productA, 'quantity' => '2', 'unit_price' => '100']],
                'payment' => ['amount' => '50', 'method' => 'cash'],
            ]],
        ])->assertOk()->json('data.0');
        $this->assertTrue($first['ok'], json_encode($first));
        $this->assertFalse($first['merged']);

        $second = $this->postJson('/api/quick-entry', [
            'rows' => [[
                'type' => 'sale',
                'date' => '2026-05-01',
                'party_id' => $customerId,
                'lines' => [
                    ['product_id' => $productA, 'quantity' => '1', 'unit_price' => '100'],
                    ['product_id' => $productB, 'quantity' => '3', 'unit_price' => '20'],
                ],
                'payment' => ['full' => true, 'method' => 'cash'],
            ]],
        ])->assertOk()->json('data.0');

        $this->assertTrue($second['ok'], json_encode($second));
        $this->assertTrue($second['merged']);
        $this->assertSame('360.0000', $second['total']);
        $this->assertSame('160.0000', $second['paid']);

        $this->assertDatabaseHas('financial_documents', ['id' => $first['document_id'], 'status' => 'superseded']);
        $this->assertDatabaseHas('financial_documents', [
            'id' => $second['document_id'],
            'status' => 'partially_paid',
            'total' => '360.0000',
            'paid_total' => '210.0000',
            'balance_due' => '150.0000',
        ]);
        $this->assertDatabaseCount('financial_document_lines', 3);
    }

    public function test_petty_rows_are_posted_and_progress_reports_where_entry_stopped(): void
    {
        $this->signIn();

        $results = $this->postJson('/api/quick-entry', [
            'rows' => [
                ['type' => 'petty', 'date' => '2026-05-03', 'category' => 'utilities', 'amount' => '120', 'notes' => 'كهرباء'],
                ['type' => 'petty', 'date' => '2026-05-07', 'category' => 'rent', 'amount' => '500'],
                ['type' => 'petty', 'date' => '2026-05-07', 'category' => 'bogus', 'amount' => '10'],
            ],
        ])->assertOk()->json('data');

        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $this->assertTrue($results[1]['ok']);
        $this->assertFalse($results[2]['ok']);
        $this->assertDatabaseHas('cash_movements', ['id' => $results[0]['movement_id'], 'status' => 'posted', 'category' => 'utilities', 'party_id' => null]);

        $progress = $this->getJson('/api/quick-entry/progress?from=2026-04-01')->assertOk()->json('data');

        $this->assertSame('2026-05-07', $progress['petty']['last']);
        $this->assertSame(1, $progress['petty']['days']['2026-05-03']);
        $this->assertNull($progress['sale']['last']);
    }

    public function test_attendance_and_staff_rows_are_saved_and_appear_in_progress(): void
    {
        $this->signIn();

        $staffId = (int) $this->postJson('/api/staff', [
            'name' => 'Quick Worker', 'job_title' => 'Clerk', 'basis' => 'month', 'rate' => '3000', 'monthly_allowance' => '0',
            'currency' => 'ILS', 'started_on' => '2026-01-01',
        ])->assertCreated()->json('data.id');

        $results = $this->postJson('/api/quick-entry', [
            'rows' => [
                ['type' => 'attendance', 'date' => '2026-05-04', 'staff_id' => $staffId, 'attendance_status' => 'present'],
                ['type' => 'attendance', 'date' => '2026-05-05', 'staff_id' => $staffId, 'attendance_status' => 'absent', 'notes' => 'مرض'],
                ['type' => 'attendance', 'date' => '2025-12-01', 'staff_id' => $staffId, 'attendance_status' => 'present'],
                ['type' => 'staff', 'date' => '2026-05-05', 'staff_id' => $staffId, 'staff_kind' => 'advance', 'amount' => '200'],
            ],
        ])->assertOk()->json('data');

        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $this->assertTrue($results[1]['ok'], json_encode($results[1]));
        $this->assertFalse($results[2]['ok']);
        $this->assertTrue($results[3]['ok'], json_encode($results[3]));
        $this->assertDatabaseHas('staff_attendances', ['staff_member_id' => $staffId, 'status' => 'absent']);
        $this->assertDatabaseHas('staff_entries', ['staff_member_id' => $staffId, 'kind' => 'advance', 'amount' => '-200.0000']);

        $progress = $this->getJson('/api/quick-entry/progress?from=2026-04-01')->assertOk()->json('data');

        $this->assertSame('2026-05-05', $progress['attendance']['last']);
        $this->assertSame(1, $progress['attendance']['days']['2026-05-04']);
        $this->assertSame('2026-05-05', $progress['staff']['last']);
    }

    public function test_a_petty_item_spelled_a_little_differently_keeps_the_spelling_already_in_use(): void
    {
        $this->signIn();

        $this->postJson('/api/quick-entry', ['rows' => [
            ['type' => 'petty', 'date' => '2026-05-03', 'category' => 'operating_expense', 'amount' => '10', 'item' => 'ضيافة'],
        ]])->assertOk();

        $this->postJson('/api/quick-entry', ['rows' => [
            ['type' => 'petty', 'date' => '2026-05-04', 'category' => 'operating_expense', 'amount' => '12', 'item' => ' ضيافه '],
            ['type' => 'petty', 'date' => '2026-05-05', 'category' => 'operating_expense', 'amount' => '8', 'item' => 'فطور'],
        ]])->assertOk();

        $names = collect($this->getJson('/api/quick-entry/petty-items')->assertOk()->json('data'))->pluck('name', 'name')->keys()->sort()->values()->all();

        $this->assertSame(['ضيافة', 'فطور'], $names);
        $this->assertSame('ضيافة', DB::table('cash_movements')->whereDate('movement_date', '2026-05-04')->value('cost_center'));
    }

    public function test_usage_counts_show_which_party_is_used_most(): void
    {
        $this->signIn();

        $busy = $this->party('customer', 'Mohammad Busy');
        $quiet = $this->party('customer', 'Mohammad Quiet');

        $this->postJson('/api/quick-entry', ['rows' => [
            ['type' => 'receipt', 'date' => '2026-02-06', 'party_id' => $busy, 'payment' => ['amount' => '10', 'method' => 'cash']],
            ['type' => 'receipt', 'date' => '2026-02-07', 'party_id' => $busy, 'payment' => ['amount' => '10', 'method' => 'cash']],
            ['type' => 'receipt', 'date' => '2026-02-08', 'party_id' => $quiet, 'payment' => ['amount' => '10', 'method' => 'cash']],
        ]])->assertOk();

        $parties = $this->getJson('/api/quick-entry/usage')->assertOk()->json('data.parties');

        $this->assertSame(2, $parties[(string) $busy]);
        $this->assertSame(1, $parties[(string) $quiet]);
    }

    public function test_a_supplier_can_be_given_the_customer_role_with_one_patch(): void
    {
        $this->signIn();

        $id = $this->party('supplier', 'Bahaa Supplier');

        $this->patchJson("/api/parties/{$id}", ['roles' => ['supplier', 'customer']])
            ->assertOk()
            ->assertJsonCount(2, 'data.roles');

        $lookups = collect($this->getJson('/api/finance/lookups')->assertOk()->json('parties'))->firstWhere('id', $id);

        $this->assertEqualsCanonicalizing(['customer', 'supplier'], $lookups['roles']);
    }

    public function test_hourly_attendance_keeps_hours_overtime_and_a_typed_day_amount(): void
    {
        $this->signIn();

        $staffId = (int) $this->postJson('/api/staff', [
            'name' => 'Hourly Worker', 'job_title' => 'Packer', 'basis' => 'hour', 'rate' => '10', 'monthly_allowance' => '0',
            'currency' => 'ILS', 'started_on' => '2026-01-01',
        ])->assertCreated()->json('data.id');

        $results = $this->postJson('/api/quick-entry', [
            'rows' => [
                ['type' => 'attendance', 'date' => '2026-05-04', 'staff_id' => $staffId, 'attendance_status' => 'present', 'quantity' => 8, 'overtime_hours' => 2, 'overtime_rate' => 15],
                ['type' => 'attendance', 'date' => '2026-05-05', 'staff_id' => $staffId, 'attendance_status' => 'present'],
            ],
        ])->assertOk()->json('data');

        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $this->assertFalse($results[1]['ok']);
        $this->assertDatabaseHas('staff_attendances', ['staff_member_id' => $staffId, 'status' => 'present', 'quantity' => '8.0000', 'overtime_hours' => '2.0000', 'overtime_rate' => '15.0000']);
    }

    public function test_production_can_use_material_bought_the_same_day_even_when_entered_before_the_purchase(): void
    {
        $this->signIn();

        $warehouse = Warehouse::create(['code' => 'MAIN', 'name' => 'Main', 'is_default' => true]);
        $resin = Product::factory()->create(['type' => 'raw_material', 'name' => 'Same Day Resin', 'unit' => 'kg', 'track_inventory' => true]);
        $box = Product::factory()->create(['type' => 'product', 'name' => 'Same Day Box', 'unit' => 'piece', 'track_inventory' => true]);
        $supplierId = $this->party('supplier', 'Resin Supplier');

        $this->postJson("/api/products/{$box->id}/production-recipe", [
            'components' => [[
                'name' => 'Resin',
                'options' => [['raw_material_id' => $resin->id, 'quantity_per_unit' => '0.2500', 'is_default' => true]],
            ]],
        ])->assertCreated();

        $results = $this->postJson('/api/quick-entry', [
            'rows' => [
                ['type' => 'prod', 'date' => '2026-05-10', 'product_id' => $box->id, 'quantity' => '100'],
                [
                    'type' => 'purchase',
                    'date' => '2026-05-10',
                    'party_id' => $supplierId,
                    'affects_stock' => true,
                    'lines' => [['product_id' => $resin->id, 'quantity' => '100', 'unit_price' => '3']],
                ],
            ],
        ])->assertOk()->json('data');

        $this->assertTrue($results[1]['ok'], json_encode($results[1]));
        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $this->assertEqualsWithDelta(75.0, (float) DB::table('inventory_balances')->where('product_id', $resin->id)->where('warehouse_id', $warehouse->id)->value('on_hand'), 0.0001);
        $this->assertEqualsWithDelta(100.0, (float) DB::table('inventory_balances')->where('product_id', $box->id)->where('warehouse_id', $warehouse->id)->value('on_hand'), 0.0001);

        $twice = $this->postJson('/api/quick-entry', [
            'rows' => [['type' => 'prod', 'date' => '2026-05-10', 'product_id' => $box->id, 'quantity' => '100']],
        ])->assertOk()->json('data.0');

        $this->assertFalse($twice['ok']);
        $this->assertStringContainsString('PR-000001', $twice['message']);
        $this->assertDatabaseCount('production_runs', 1);

        $short = $this->postJson('/api/quick-entry', [
            'rows' => [['type' => 'prod', 'date' => '2026-05-11', 'product_id' => $box->id, 'quantity' => '1000']],
        ])->assertOk()->json('data.0');

        $this->assertFalse($short['ok']);
        $this->assertDatabaseCount('production_runs', 1);
    }

    public function test_balances_endpoint_reports_what_a_party_owes_and_what_we_owe_it(): void
    {
        $this->signIn();
        $both = $this->party('customer', 'Balance Customer');
        $productId = $this->product('Balance Product');

        $this->postJson('/api/quick-entry', ['rows' => [[
            'type' => 'sale',
            'date' => '2026-05-01',
            'party_id' => $both,
            'lines' => [['product_id' => $productId, 'quantity' => '4', 'unit_price' => '1000']],
        ]]])->assertOk();

        $this->getJson("/api/quick-entry/balances?ids[]={$both}")
            ->assertOk()
            ->assertJsonPath("data.{$both}.owed_to_us", 4000)
            ->assertJsonPath("data.{$both}.we_owe", 0);
    }

    public function test_a_typed_discount_on_a_receipt_closes_the_leftover_across_open_invoices(): void
    {
        $this->signIn();
        $customerId = $this->party('customer', 'Almost Paid');
        $productId = $this->product('Settlement Product');
        $first = $this->issuedInvoice($customerId, $productId, '3000', '2026-05-01');
        $second = $this->issuedInvoice($customerId, $productId, '725', '2026-05-02');

        $result = $this->postJson('/api/quick-entry', ['rows' => [[
            'type' => 'receipt',
            'date' => '2026-05-10',
            'party_id' => $customerId,
            'payment' => ['amount' => '3600', 'method' => 'cash'],
            'settlement_discount' => 125,
        ]]])->assertOk()->json('data.0');

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame('125.0000', $result['discount']);
        $this->assertDatabaseHas('financial_documents', ['id' => $first, 'status' => 'paid', 'balance_due' => '0.0000']);
        $this->assertDatabaseHas('financial_documents', ['id' => $second, 'status' => 'paid', 'balance_due' => '0.0000']);
        $this->assertDatabaseHas('party_adjustments', ['party_id' => $customerId, 'amount' => '125.0000', 'status' => 'posted', 'financial_document_id' => $first]);

        $tooMuch = $this->postJson('/api/quick-entry', ['rows' => [[
            'type' => 'receipt',
            'date' => '2026-05-11',
            'party_id' => $customerId,
            'payment' => ['amount' => '10', 'method' => 'cash'],
            'settlement_discount' => 50,
        ]]])->assertOk()->json('data.0');

        $this->assertFalse($tooMuch['ok']);
        $this->assertDatabaseCount('party_adjustments', 1);
    }

    public function test_the_settlement_discount_endpoint_closes_what_is_left_after_a_payment(): void
    {
        $this->signIn();
        $supplierId = $this->party('supplier', 'Forgiving Supplier');
        $productId = $this->product('Forgive Product');
        $invoice = $this->purchaseInvoice($supplierId, $productId, '1000', '2026-05-01');

        $this->postJson('/api/finance/settlement-discount', ['party_id' => $supplierId, 'side' => 'supplier', 'amount' => 30, 'date' => '2026-05-02'])
            ->assertCreated()->assertJsonPath('data.discount', '30.0000');

        $this->assertDatabaseHas('financial_documents', ['id' => $invoice, 'status' => 'partially_paid', 'balance_due' => '970.0000']);

        $this->postJson('/api/finance/settlement-discount', ['party_id' => $supplierId, 'side' => 'supplier', 'amount' => 5000, 'date' => '2026-05-02'])
            ->assertUnprocessable();
    }

    public function test_an_invoice_can_be_paid_with_cash_and_several_cheques_at_once(): void
    {
        $this->signIn();
        $customerId = $this->party('customer', 'Mixed Payer');
        $productId = $this->product('Mixed Pay Product');

        $result = $this->postJson('/api/quick-entry', ['rows' => [[
            'type' => 'sale',
            'date' => '2026-05-01',
            'party_id' => $customerId,
            'lines' => [['product_id' => $productId, 'quantity' => '1', 'unit_price' => '3000']],
            'payment' => [
                'amount' => '1000',
                'method' => 'cash',
                'extra' => [
                    ['method' => 'check', 'amount' => '1200', 'check_number' => '101', 'check_due_date' => '2026-07-01'],
                    ['method' => 'check', 'amount' => '800', 'check_number' => '102', 'check_due_date' => '2026-08-01'],
                ],
            ],
        ]]])->assertOk()->json('data.0');

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame(3, $result['payments']);
        $this->assertSame('3000.0000', $result['paid']);
        $this->assertDatabaseHas('financial_documents', ['id' => $result['document_id'], 'status' => 'paid']);
        $this->assertDatabaseHas('cash_movements', ['check_number' => '101', 'amount' => '1200.0000', 'direction' => 'incoming']);
        $this->assertDatabaseHas('cash_movements', ['check_number' => '102', 'amount' => '800.0000']);
        $this->assertDatabaseCount('cash_movements', 3);

        $full = $this->postJson('/api/quick-entry', ['rows' => [[
            'type' => 'sale',
            'date' => '2026-05-02',
            'party_id' => $customerId,
            'lines' => [['product_id' => $productId, 'quantity' => '1', 'unit_price' => '500']],
            'payment' => [
                'full' => true,
                'method' => 'cash',
                'extra' => [['method' => 'check', 'amount' => '200', 'check_number' => '103', 'check_due_date' => '2026-09-01']],
            ],
        ]]])->assertOk()->json('data.0');

        $this->assertTrue($full['ok'], json_encode($full));
        $this->assertSame('500.0000', $full['paid']);
        $this->assertDatabaseHas('cash_movements', ['method' => 'cash', 'amount' => '300.0000']);
    }

    public function test_a_check_is_a_duplicate_only_when_party_due_date_number_and_bank_all_match(): void
    {
        $this->signIn();
        $first = $this->party('customer', 'Check Owner One');
        $second = $this->party('customer', 'Check Owner Two');

        $row = fn (int $party, string $due, ?string $bank): array => [
            'type' => 'receipt', 'date' => '2026-05-02', 'party_id' => $party,
            'payment' => ['amount' => '100', 'method' => 'check', 'check_number' => '28', 'check_due_date' => $due, 'check_bank' => $bank],
        ];
        $save = fn (array $rows): array => $this->postJson('/api/quick-entry', ['rows' => $rows])->assertOk()->json('data.0');

        $this->assertTrue($save([$row($first, '2026-12-01', 'Palestine Investment Bank')])['ok']);

        // Same party, due date and number (the bank is not written): it is the same check.
        $this->assertFalse($save([$row($first, '2026-12-01', null)])['ok']);
        $this->assertFalse($save([$row($first, '2026-12-01', 'Palestine Investment Bank')])['ok']);

        // The same number from another party, on another due date, or at another bank is a different check.
        $this->assertTrue($save([$row($second, '2026-12-01', null)])['ok']);
        $this->assertTrue($save([$row($first, '2027-01-01', null)])['ok']);
        $this->assertTrue($save([$row($first, '2026-12-01', 'Bank of Palestine')])['ok']);
        $this->assertDatabaseHas('cash_movements', ['check_number' => '28', 'check_bank' => 'Bank of Palestine']);
    }

    public function test_a_purchase_can_be_paid_by_endorsing_a_check_on_hand(): void
    {
        $this->signIn();
        $customerId = $this->party('customer', 'Check Giver');
        $supplierId = $this->party('supplier', 'Check Receiver');
        $productId = $this->product('Quick Product E');

        $received = $this->postJson('/api/quick-entry', [
            'rows' => [[
                'type' => 'receipt',
                'date' => '2026-01-01',
                'party_id' => $customerId,
                'payment' => ['amount' => '300', 'method' => 'check', 'check_number' => 'CH-77', 'check_due_date' => '2026-06-01'],
            ]],
        ])->assertOk()->json('data.0');
        $this->assertTrue($received['ok'], json_encode($received));

        $this->getJson('/api/finance/cash-movements/cheques-on-hand')
            ->assertOk()->assertJsonPath('data.0.id', $received['movement_id']);

        $paid = $this->postJson('/api/quick-entry', [
            'rows' => [[
                'type' => 'purchase',
                'date' => '2026-02-01',
                'party_id' => $supplierId,
                'lines' => [['product_id' => $productId, 'quantity' => '1', 'unit_price' => '300']],
                'payment' => ['amount' => '300', 'method' => 'check', 'endorsed_movement_id' => $received['movement_id']],
            ]],
        ])->assertOk()->json('data.0');

        $this->assertTrue($paid['ok'], json_encode($paid));
        $this->assertDatabaseHas('financial_documents', ['id' => $paid['document_id'], 'status' => 'paid']);
        $this->assertDatabaseHas('cash_movements', ['id' => $paid['movement_id'], 'direction' => 'outgoing', 'check_number' => 'CH-77']);

        $this->getJson('/api/finance/cash-movements/cheques-on-hand')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_manual_staff_entry_can_be_corrected_to_another_day_with_an_audit(): void
    {
        $this->signIn();
        $staffId = (int) $this->postJson('/api/staff', [
            'name' => 'Quick Worker', 'job_title' => 'Clerk', 'basis' => 'month', 'rate' => '3000', 'monthly_allowance' => '0',
            'currency' => 'ILS', 'started_on' => '2026-01-01',
        ])->assertCreated()->json('data.id');
        $result = $this->postJson('/api/quick-entry', ['rows' => [
            ['type' => 'staff', 'date' => '2026-05-05', 'staff_id' => $staffId, 'staff_kind' => 'advance', 'amount' => '200'],
        ]])->assertOk()->json('data.0');
        $this->assertTrue($result['ok']);
        $id = (int) $result['staff_entry_id'];

        $this->patchJson("/api/staff/{$staffId}/entries/{$id}", [
            'amount' => '150', 'occurred_on' => '2026-05-08', 'notes' => 'Corrected date', 'reason' => 'Correct paper receipt',
        ])->assertOk();
        $this->assertDatabaseHas('staff_entries', ['id' => $id, 'occurred_on' => '2026-05-08', 'amount' => '-150.0000']);
        $this->assertDatabaseHas('staff_corrections', ['entity' => 'entry', 'entity_id' => $id, 'action' => 'update']);

        $this->patchJson("/api/staff/{$staffId}/entries/{$id}", [
            'amount' => '50', 'occurred_on' => '2025-12-31', 'reason' => 'Invalid date',
        ])->assertUnprocessable();
        $this->assertDatabaseHas('staff_entries', ['id' => $id, 'occurred_on' => '2026-05-08', 'amount' => '-150.0000']);
    }

    public function test_unavailable_savings_row_does_not_hide_a_successful_row(): void
    {
        $this->signIn();
        $id = (int) $this->postJson('/api/finance/savings-groups', [
            'name' => 'Historical savings', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
            'installment' => '100', 'installments' => 12, 'expected_payout' => '1200',
        ])->assertOk()->json('data.id');
        DB::table('finance_savings_groups')->where('id', $id)->update(['currency' => 'USD']);

        $results = $this->postJson('/api/quick-entry', ['rows' => [
            ['type' => 'petty', 'date' => '2026-05-05', 'category' => 'operating_expense', 'amount' => '10', 'item' => 'Office'],
            ['type' => 'savings', 'date' => '2026-05-05', 'party_id' => $id, 'financial_kind' => 'contribution', 'financial_method' => 'cash', 'amount' => '100'],
        ]])->assertOk()->json('data');

        $this->assertTrue($results[0]['ok']);
        $this->assertFalse($results[1]['ok']);
        $this->assertDatabaseHas('cash_movements', ['id' => $results[0]['movement_id']]);
        $this->assertDatabaseMissing('finance_savings_entries', ['group_id' => $id]);
    }

    private function purchaseInvoice(int $partyId, int $productId, string $price, string $date): int
    {
        $id = (int) $this->postJson('/api/finance/documents', [
            'kind' => 'purchase_invoice', 'party_id' => $partyId, 'issue_date' => $date, 'currency' => 'ILS',
            'lines' => [['product_id' => $productId, 'description' => 'Line', 'quantity' => '1', 'unit' => 'unit', 'unit_price' => $price, 'discount_percent' => '0', 'tax_rate' => '0', 'affects_inventory' => false]],
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/finance/documents/{$id}/issue", ['acknowledge_warnings' => true])->assertOk();

        return $id;
    }

    private function signIn(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Quick entry workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $this->actingAs($user)->withSession([
            OrganizationAccess::SESSION_KEY => $organization->id,
        ]);
    }

    private function party(string $role, string $name): int
    {
        return (int) $this->postJson('/api/parties', [
            'type' => 'company',
            'company_name' => $name,
            'roles' => [$role],
        ])->assertCreated()->json('data.id');
    }

    private function product(string $name): int
    {
        return (int) $this->postJson('/api/products', [
            'type' => 'product',
            'name' => $name,
            'sku' => null,
            'unit' => 'unit',
            'unit_price' => '100.0000',
            'cost_price' => '50.0000',
            'tax_rate' => '0',
        ])->assertCreated()->json('data.id');
    }

    private function issuedInvoice(int $partyId, int $productId, string $price, string $date): int
    {
        $id = (int) $this->postJson('/api/finance/documents', [
            'kind' => 'sale_invoice',
            'party_id' => $partyId,
            'issue_date' => $date,
            'currency' => 'ILS',
            'lines' => [[
                'product_id' => $productId,
                'description' => 'Older invoice line',
                'quantity' => '1',
                'unit' => 'unit',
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
