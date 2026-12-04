<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Balances stay exact with tax, discount and shipping on the invoice, and when
 * manual adjustments are created, edited and voided around it.
 */
class PartyAdjustmentTaxIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Adjustment workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)->withSession([
            OrganizationAccess::SESSION_KEY => $organization->id,
        ]);
    }

    public function test_tax_discount_and_shipping_land_on_the_exact_invoice_total_and_undo_cleanly(): void
    {
        $customer = $this->party('customer');

        // 3 x 100 = 300, 10% discount = 270, 16% tax = 43.20, shipping 7 => 320.20
        $invoice = $this->issueTaxedInvoice('sale_invoice', $customer, '3', '100', '10', '16', '7');
        $this->assertPosition($customer, 'customer', 320.20);

        $this->postReceipt($customer, '120.20', $invoice);
        $this->assertPosition($customer, 'customer', 200.00);

        $this->postJson("/api/finance/documents/{$invoice}/void", ['reason' => 'Voided for the test'])->assertOk();
        // The receipt stays as advance credit (the customer is owed 120.20).
        $this->assertPosition($customer, 'customer', -120.20);
    }

    public function test_adjustment_create_edit_and_void_restore_the_balance_exactly(): void
    {
        $customer = $this->party('customer');
        $this->issueTaxedInvoice('sale_invoice', $customer, '1', '100', '0', '0', '0');
        $this->assertPosition($customer, 'customer', 100.0);

        $adjustment = (int) $this->postJson("/api/parties/{$customer}/adjustments", [
            'side' => 'customer',
            'direction' => 'owed_to_us',
            'amount' => '25.50',
            'adjustment_date' => '2026-09-22',
            'reason' => 'Late fee',
        ])->assertCreated()->json('data.id');
        $this->assertPosition($customer, 'customer', 125.50);

        $this->patchJson("/api/parties/{$customer}/adjustments/{$adjustment}", [
            'amount' => '10',
            'adjustment_date' => '2026-09-22',
        ])->assertOk();
        $this->assertPosition($customer, 'customer', 110.0);

        $this->postJson("/api/parties/{$customer}/adjustments/{$adjustment}/void", ['reason' => 'Fee waived by owner'])->assertOk();
        $this->assertPosition($customer, 'customer', 100.0);

        $this->postJson("/api/parties/{$customer}/adjustments/{$adjustment}/void", ['reason' => 'Fee waived twice'])->assertUnprocessable();
        $this->assertPosition($customer, 'customer', 100.0, 'Voiding twice must not move the balance again');
    }

    public function test_a_we_owe_adjustment_reduces_what_the_customer_owes_and_invalid_amounts_are_refused(): void
    {
        $customer = $this->party('customer');
        $this->issueTaxedInvoice('sale_invoice', $customer, '1', '100', '0', '0', '0');

        $this->postJson("/api/parties/{$customer}/adjustments", [
            'side' => 'customer', 'direction' => 'we_owe', 'amount' => '30',
            'adjustment_date' => '2026-09-22', 'reason' => 'Goodwill credit',
        ])->assertCreated();
        $this->assertPosition($customer, 'customer', 70.0);

        foreach (['0', '-5', 'abc'] as $bad) {
            $this->postJson("/api/parties/{$customer}/adjustments", [
                'side' => 'customer', 'direction' => 'owed_to_us', 'amount' => $bad,
                'adjustment_date' => '2026-09-22', 'reason' => 'Bad amount',
            ])->assertUnprocessable();
        }

        $this->postJson("/api/parties/{$customer}/adjustments", [
            'side' => 'customer', 'direction' => 'owed_to_us', 'amount' => '5',
            'adjustment_date' => '2999-01-01', 'reason' => 'Future dated',
        ])->assertUnprocessable();

        $this->assertPosition($customer, 'customer', 70.0, 'Refused adjustments must not change the balance');
    }

    public function test_supplier_invoice_with_tax_and_an_adjustment_mirror_the_customer_side(): void
    {
        $supplier = $this->party('supplier');
        $invoice = $this->issueTaxedInvoice('purchase_invoice', $supplier, '2', '50', '0', '16', '0');
        $this->assertPosition($supplier, 'supplier', 116.0);

        $adjustment = (int) $this->postJson("/api/parties/{$supplier}/adjustments", [
            'side' => 'supplier', 'direction' => 'we_owe', 'amount' => '4',
            'adjustment_date' => '2026-09-22', 'reason' => 'Freight charge',
        ])->assertCreated()->json('data.id');
        $this->assertPosition($supplier, 'supplier', 120.0);

        $this->postJson("/api/parties/{$supplier}/adjustments/{$adjustment}/void", ['reason' => 'Freight reversed'])->assertOk();
        $this->assertPosition($supplier, 'supplier', 116.0);

        $this->postJson("/api/finance/documents/{$invoice}/void", ['reason' => 'Supplier cancelled'])->assertOk();
        $this->assertPosition($supplier, 'supplier', 0.0);
    }

    private function assertPosition(int $partyId, string $side, float $expected, string $message = ''): void
    {
        $positions = $this->getJson("/api/parties/{$partyId}/account?date_from=2020-01-01&date_to=2030-12-31&scope=all")
            ->assertOk()->json('positions');

        $this->assertEqualsWithDelta($expected, (float) $positions[$side], 0.005, "Statement {$side}. {$message}");

        $row = collect($this->getJson('/api/parties?status=active&per_page=100')->assertOk()->json('data'))
            ->firstWhere('id', $partyId);

        $this->assertEqualsWithDelta($expected, (float) $row['balance_summary'][$side.'_position'], 0.005, "List {$side}. {$message}");
    }

    private function party(string $role): int
    {
        return (int) $this->postJson('/api/parties', [
            'type' => 'company',
            'company_name' => 'Adj Party '.uniqid(),
            'roles' => [$role],
        ])->assertCreated()->json('data.id');
    }

    private function issueTaxedInvoice(string $kind, int $partyId, string $qty, string $price, string $discount, string $tax, string $shipping): int
    {
        $id = (int) $this->postJson('/api/finance/documents', [
            'kind' => $kind,
            'party_id' => $partyId,
            'issue_date' => '2026-09-20',
            'due_date' => '2026-09-20',
            'activity_type' => 'services',
            'market_type' => 'local',
            'currency' => 'ILS',
            'exchange_rate' => '1',
            'shipping_total' => $shipping,
            'lines' => [[
                'description' => 'Service',
                'quantity' => $qty,
                'unit' => 'service',
                'unit_price' => $price,
                'discount_percent' => $discount,
                'tax_rate' => $tax,
                'affects_inventory' => false,
            ]],
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/finance/documents/{$id}/issue", ['acknowledge_warnings' => true])->assertOk();

        return $id;
    }

    private function postReceipt(int $partyId, string $amount, int $invoiceId): void
    {
        $id = (int) $this->postJson('/api/finance/cash-movements', [
            'direction' => 'incoming',
            'category' => 'customer_receipt',
            'party_id' => $partyId,
            'amount' => $amount,
            'currency' => 'ILS',
            'movement_date' => '2026-09-21',
            'method' => 'cash',
            'allocations' => [['financial_document_id' => $invoiceId, 'amount' => $amount]],
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/finance/cash-movements/{$id}/post", ['acknowledge_duplicate' => true])->assertSuccessful();
    }
}
