<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Money must never drift: every create/edit/void/delete/reverse of an invoice,
 * receipt or payment has to leave the party balance exactly where the maths
 * says, and the account statement and the party list (two independent
 * implementations) must agree after every single step.
 */
class PartyLedgerIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private int $partyCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Ledger workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)->withSession([
            OrganizationAccess::SESSION_KEY => $organization->id,
        ]);
    }

    public function test_customer_invoice_and_receipt_lifecycle_always_lands_on_the_exact_balance(): void
    {
        $customer = $this->party('customer');
        $this->assertLedger($customer, 0, 0);

        $draft = $this->draftInvoice('sale_invoice', $customer, '100');
        $this->assertLedger($customer, 0, 0, 'A draft invoice must not touch the balance');

        $this->issue($draft);
        $this->assertLedger($customer, 100, 0);

        $draftReceipt = $this->draftReceipt($customer, '60', $draft);
        $this->assertLedger($customer, 100, 0, 'A draft receipt must not touch the balance');

        $this->postJson("/api/finance/cash-movements/{$draftReceipt}/post")->assertOk();
        $this->assertLedger($customer, 40, 0);

        $this->postJson("/api/finance/cash-movements/{$draftReceipt}/reverse", ['reason' => 'Wrong customer'])->assertSuccessful();
        $this->assertLedger($customer, 100, 0, 'Reversing a receipt must restore the exact previous balance');

        $receipt = $this->postedReceipt($customer, '60', $draft);
        $this->assertLedger($customer, 40, 0);

        $correctionDraft = $this->postJson("/api/finance/cash-movements/{$receipt}/correct", ['reason' => 'Amount was 70'])
            ->assertCreated()->json('data.id');
        $this->assertLedger($customer, 40, 0, 'Starting a correction changes nothing until it is posted');

        $this->patchJson("/api/finance/cash-movements/{$correctionDraft}", [
            'party_id' => $customer,
            'category' => 'customer_receipt',
            'amount' => '70',
            'currency' => 'ILS',
            'movement_date' => '2026-09-21',
            'method' => 'cash',
            'allocations' => [['financial_document_id' => $draft, 'amount' => '70']],
        ])->assertOk();
        $this->postJson("/api/finance/cash-movements/{$correctionDraft}/post")->assertOk();
        $this->assertLedger($customer, 30, 0, 'The corrected receipt replaces the original, it never adds to it');

        $this->postJson("/api/finance/documents/{$draft}/void", ['reason' => 'Entered by mistake'])->assertOk();
        $this->assertLedger($customer, -70, 70, 'A voided invoice leaves its receipt as advance credit');

        $this->deleteJson("/api/finance/documents/{$draft}")->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertLedger($customer, -70, 70, 'An invoice with payment history cannot be deleted, and nothing moves');

        $this->postJson("/api/finance/cash-movements/{$correctionDraft}/reverse", ['reason' => 'Refunded in cash'])->assertSuccessful();
        $this->assertLedger($customer, 0, 0, 'After undoing everything the balance is exactly zero');
    }

    public function test_correcting_an_invoice_never_double_counts_the_superseded_version(): void
    {
        $customer = $this->party('customer');

        $original = $this->issuedInvoice('sale_invoice', $customer, '100');
        $this->assertLedger($customer, 100, 0);

        $first = $this->correctInvoice($original, $customer, '80');
        $this->assertLedger($customer, 80, 0);

        $second = $this->correctInvoice($first, $customer, '120');
        $this->assertLedger($customer, 120, 0);

        $this->assertDatabaseHas('financial_documents', ['id' => $original, 'status' => 'superseded']);
        $this->assertDatabaseHas('financial_documents', ['id' => $first, 'status' => 'superseded']);

        $this->postJson("/api/finance/documents/{$second}/void", ['reason' => 'Cancelled by user'])->assertOk();
        $this->assertLedger($customer, 0, 0);
    }

    public function test_a_correction_that_is_started_but_never_issued_leaves_the_original_untouched(): void
    {
        $customer = $this->party('customer');
        $original = $this->issuedInvoice('sale_invoice', $customer, '100');

        $correction = $this->postJson("/api/finance/documents/{$original}/correct", ['reason' => 'Typo in the price'])
            ->assertCreated()->json('data.id');
        $this->assertLedger($customer, 100, 0);

        $this->deleteJson("/api/finance/documents/{$correction}")->assertNoContent();
        $this->assertLedger($customer, 100, 0);
        $this->assertDatabaseHas('financial_documents', ['id' => $original, 'status' => 'issued']);
    }

    public function test_rejected_operations_never_change_any_balance(): void
    {
        $customer = $this->party('customer');
        $other = $this->party('customer');

        $invoice = $this->issuedInvoice('sale_invoice', $customer, '100');
        $otherInvoice = $this->issuedInvoice('sale_invoice', $other, '50');
        $receipt = $this->postedReceipt($customer, '40', $invoice);

        $this->assertLedger($customer, 60, 0);
        $this->assertLedger($other, 50, 0);

        $this->postJson("/api/finance/documents/{$invoice}/issue", ['acknowledge_warnings' => true])
            ->assertUnprocessable();
        $this->assertLedger($customer, 60, 0, 'Issuing twice must not double the invoice');

        $this->postJson('/api/finance/cash-movements', $this->receiptPayload($customer, '100', $invoice))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('allocations');
        $this->assertLedger($customer, 60, 0, 'Paying more than the invoice balance is refused');

        $this->draftReceipt($customer, '60', $invoice);
        $this->assertLedger($customer, 60, 0, 'Drafts that are not posted stay invisible');

        $this->postJson('/api/finance/cash-movements', $this->receiptPayload($customer, '10', $otherInvoice))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('allocations');

        $this->patchJson("/api/finance/cash-movements/{$receipt}", $this->receiptPayload($customer, '1', $invoice))
            ->assertUnprocessable();

        $this->postJson("/api/finance/cash-movements/{$receipt}/post")->assertUnprocessable();

        $this->deleteJson("/api/finance/documents/{$invoice}")->assertUnprocessable();

        $this->postJson("/api/finance/cash-movements/{$receipt}/reverse", ['reason' => 'Entered by mistake'])->assertSuccessful();
        $this->postJson("/api/finance/cash-movements/{$receipt}/reverse", ['reason' => 'Reversing again'])->assertUnprocessable();

        $this->postJson("/api/finance/documents/{$otherInvoice}/void", ['reason' => 'Voiding it now'])->assertOk();
        $this->postJson("/api/finance/documents/{$otherInvoice}/void", ['reason' => 'Voiding it now'])->assertUnprocessable();

        $this->assertLedger($other, 0, 0);
        $this->assertLedger($customer, 100, 0, 'Reversing once restores 100, reversing twice is refused');
    }

    public function test_supplier_side_mirrors_the_same_guarantees(): void
    {
        $supplier = $this->party('supplier');

        $purchase = $this->issuedInvoice('purchase_invoice', $supplier, '200');
        $this->assertSupplierLedger($supplier, 200);

        $payment = $this->postedPayment($supplier, '50', $purchase);
        $this->assertSupplierLedger($supplier, 150);

        $this->postJson("/api/finance/cash-movements/{$payment}/reverse", ['reason' => 'Bounced transfer'])->assertSuccessful();
        $this->assertSupplierLedger($supplier, 200);

        $payment = $this->postedPayment($supplier, '50', $purchase);
        $correctionDraft = $this->postJson("/api/finance/cash-movements/{$payment}/correct", ['reason' => 'Paid 80'])
            ->assertCreated()->json('data.id');
        $this->patchJson("/api/finance/cash-movements/{$correctionDraft}", $this->paymentPayload($supplier, '80', $purchase))->assertOk();
        $this->postJson("/api/finance/cash-movements/{$correctionDraft}/post")->assertOk();
        $this->assertSupplierLedger($supplier, 120);

        $this->postJson("/api/finance/documents/{$purchase}/void", ['reason' => 'Duplicate'])->assertOk();
        $this->assertSupplierLedger($supplier, -80, 80);

        $this->postJson("/api/finance/cash-movements/{$correctionDraft}/reverse", ['reason' => 'Refunded'])->assertSuccessful();
        $this->assertSupplierLedger($supplier, 0);
    }

    public function test_overpayment_becomes_advance_credit_and_applying_it_does_not_move_the_balance(): void
    {
        $customer = $this->party('customer');
        $first = $this->issuedInvoice('sale_invoice', $customer, '100');

        $this->postJson('/api/finance/cash-movements', [
            'direction' => 'incoming',
            'party_id' => $customer,
            'category' => 'customer_receipt',
            'amount' => '150',
            'currency' => 'ILS',
            'movement_date' => '2026-09-21',
            'method' => 'cash',
            'allocations' => [['financial_document_id' => $first, 'amount' => '100']],
        ])->assertCreated()->tap(fn ($r) => $this->postJson('/api/finance/cash-movements/'.$r->json('data.id').'/post')->assertOk());

        $this->assertLedger($customer, -50, 50);

        $second = $this->issuedInvoice('sale_invoice', $customer, '100', '2026-09-25');
        $this->assertLedger($customer, 50, 50, 'Second invoice raises the balance by exactly its total');

        $credits = $this->getJson("/api/finance/documents/{$second}/available-credits")->assertOk()->json('data');
        $this->assertNotEmpty($credits, 'The leftover 50 must be offered as available credit');

        $this->postJson("/api/finance/documents/{$second}/apply-credit", [
            'movement_id' => $credits[0]['id'],
            'amount' => '50',
        ])->assertOk();

        $this->assertLedger($customer, 50, 0, 'Applying credit only re-assigns money that was already counted');
        $this->getJson("/api/finance/documents/{$second}")->assertOk()->assertJsonPath('data.balance_due', '50.0000');
    }

    public function test_bounced_cheque_stops_counting_and_a_new_one_restores_it(): void
    {
        $customer = $this->party('customer');
        $invoice = $this->issuedInvoice('sale_invoice', $customer, '100');

        $cheque = $this->postJson('/api/finance/cash-movements', [
            ...$this->receiptPayload($customer, '100', $invoice),
            'method' => 'check',
            'check_number' => '7001',
            'check_bank' => 'Bank of Palestine',
            'check_due_date' => '2026-10-01',
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/finance/cash-movements/{$cheque}/post")->assertOk();
        $this->assertLedger($customer, 0, 0);

        $this->patchJson("/api/finance/cash-movements/{$cheque}/check-status", ['status' => 'bounced'])->assertOk();
        $this->assertLedger($customer, 100, 0, 'A bounced cheque no longer pays the invoice');
        $this->getJson("/api/finance/documents/{$invoice}")->assertOk()->assertJsonPath('data.balance_due', '100.0000');

        $this->postedReceipt($customer, '100', $invoice);
        $this->assertLedger($customer, 0, 0);
    }

    public function test_opening_balance_cutoff_ignores_older_activity_and_reverts_when_removed(): void
    {
        $customer = $this->party('customer');
        $this->issuedInvoice('sale_invoice', $customer, '100', '2026-08-10');
        $this->assertLedger($customer, 100, 0);

        $this->patchJson("/api/parties/{$customer}/opening-balances", [
            'customer' => ['amount' => '500', 'as_of_date' => '2026-09-01'],
        ])->assertOk();
        $this->assertLedger($customer, 500, 0, 'Activity before the carried-balance date is replaced by it');

        $this->issuedInvoice('sale_invoice', $customer, '40', '2026-09-20');
        $this->assertLedger($customer, 540, 0);

        $this->patchJson("/api/parties/{$customer}/opening-balances", [
            'customer' => ['amount' => '450', 'as_of_date' => '2026-09-01'],
        ])->assertOk();
        $this->assertLedger($customer, 490, 0);

        $this->deleteJson("/api/parties/{$customer}/opening-balances/customer")->assertSuccessful();
        $this->assertLedger($customer, 140, 0, 'Removing the carried balance brings the real history back');
    }

    public function test_same_day_receipts_are_merged_without_changing_the_total_and_undo_cleanly(): void
    {
        $customer = $this->party('customer');
        $first = $this->issuedInvoice('sale_invoice', $customer, '100', '2026-09-10');
        $second = $this->issuedInvoice('sale_invoice', $customer, '80', '2026-09-12');

        $this->postedReceipt($customer, '60', $first);
        $this->assertLedger($customer, 120, 0);

        $merged = $this->draftReceipt($customer, '50', $second);
        $this->postJson("/api/finance/cash-movements/{$merged}/post", ['acknowledge_duplicate' => true])->assertOk();
        $this->assertLedger($customer, 70, 0, 'Merging keeps the sum of both receipts');

        $this->getJson("/api/finance/documents/{$first}")->assertOk()->assertJsonPath('data.balance_due', '40.0000');
        $this->getJson("/api/finance/documents/{$second}")->assertOk()->assertJsonPath('data.balance_due', '30.0000');

        $this->postJson("/api/finance/cash-movements/{$merged}/reverse", ['reason' => 'Undo the day'])->assertSuccessful();
        $this->assertLedger($customer, 180, 0, 'Reversing the merged receipt returns both amounts');
        $this->getJson("/api/finance/documents/{$first}")->assertOk()->assertJsonPath('data.balance_due', '100.0000');
        $this->getJson("/api/finance/documents/{$second}")->assertOk()->assertJsonPath('data.balance_due', '80.0000');
    }

    public function test_a_party_that_is_customer_and_supplier_keeps_each_side_exact(): void
    {
        $dual = $this->party('customer', ['customer', 'supplier']);

        $sale = $this->issuedInvoice('sale_invoice', $dual, '100', '2026-09-10');
        $purchase = $this->issuedInvoice('purchase_invoice', $dual, '30', '2026-09-11');

        $ledger = $this->ledger($dual);
        $this->assertEqualsWithDelta(70.0, $ledger['net'], 0.0001, 'Net is what the party really owes us');
        $listed = $this->listedBalance($dual);
        $this->assertEqualsWithDelta($ledger['net'], $listed['customer_position'] - $listed['supplier_position'], 0.0001);

        $this->postJson("/api/finance/documents/{$purchase}/void", ['reason' => 'Entered by mistake'])->assertOk();
        $this->postJson("/api/finance/documents/{$sale}/void", ['reason' => 'Entered by mistake'])->assertOk();

        $after = $this->ledger($dual);
        $this->assertEqualsWithDelta(0.0, $after['net'], 0.0001);
    }

    public function test_many_operations_then_undoing_all_of_them_returns_to_exactly_zero(): void
    {
        $customer = $this->party('customer');
        $supplier = $this->party('supplier');

        $sales = [];
        $receipts = [];

        foreach (['10.25', '33.33', '0.10', '1999.99'] as $index => $amount) {
            $sales[] = $this->issuedInvoice('sale_invoice', $customer, $amount, '2026-09-'.(10 + $index));
        }

        $purchases = [
            $this->issuedInvoice('purchase_invoice', $supplier, '77.77', '2026-09-10'),
            $this->issuedInvoice('purchase_invoice', $supplier, '12.34', '2026-09-12'),
        ];

        $receipts[] = $this->postedReceipt($customer, '10.25', $sales[0]);
        $receipts[] = $this->postedReceipt($customer, '20', $sales[1], '2026-09-22');
        $payment = $this->postedPayment($supplier, '50', $purchases[0]);

        $this->assertLedger($customer, 10.25 + 33.33 + 0.10 + 1999.99 - 10.25 - 20, 0);
        $this->assertSupplierLedger($supplier, 77.77 + 12.34 - 50);

        foreach ($receipts as $receipt) {
            $this->postJson("/api/finance/cash-movements/{$receipt}/reverse", ['reason' => 'Undo everything'])->assertSuccessful();
        }
        $this->postJson("/api/finance/cash-movements/{$payment}/reverse", ['reason' => 'Undo everything'])->assertSuccessful();

        foreach (array_merge($sales, $purchases) as $document) {
            $this->postJson("/api/finance/documents/{$document}/void", ['reason' => 'Undo everything'])->assertOk();
        }

        $this->assertLedger($customer, 0, 0);
        $this->assertSupplierLedger($supplier, 0);
    }

    private function assertLedger(int $partyId, float|int $customerPosition, float|int $customerAdvance, string $message = ''): void
    {
        $this->assertBalances($partyId, (float) $customerPosition, 0.0, (float) $customerAdvance, 0.0, $message);
    }

    private function assertSupplierLedger(int $partyId, float|int $supplierPosition, float|int $supplierAdvance = 0, string $message = ''): void
    {
        $this->assertBalances($partyId, 0.0, (float) $supplierPosition, 0.0, (float) $supplierAdvance, $message);
    }

    /**
     * Assert positions on the account statement and on the party list, which are computed
     * by two independent implementations and must always agree.
     */
    private function assertBalances(int $partyId, float $customer, float $supplier, float $customerAdvance, float $supplierAdvance, string $message): void
    {
        $ledger = $this->ledger($partyId);

        $this->assertEqualsWithDelta($customer, $ledger['customer'], 0.0001, 'Customer position (statement). '.$message);
        $this->assertEqualsWithDelta($supplier, $ledger['supplier'], 0.0001, 'Supplier position (statement). '.$message);
        $this->assertEqualsWithDelta($customerAdvance, $ledger['customer_advance'], 0.0001, 'Customer advance. '.$message);
        $this->assertEqualsWithDelta($supplierAdvance, $ledger['supplier_advance'], 0.0001, 'Supplier advance. '.$message);

        $listed = $this->listedBalance($partyId);

        $this->assertEqualsWithDelta($ledger['customer'], $listed['customer_position'], 0.0001, 'Statement and party list disagree on the customer position. '.$message);
        $this->assertEqualsWithDelta($ledger['supplier'], $listed['supplier_position'], 0.0001, 'Statement and party list disagree on the supplier position. '.$message);
    }

    /**
     * @return array{customer: float, supplier: float, net: float, customer_advance: float, supplier_advance: float}
     */
    private function ledger(int $partyId): array
    {
        $positions = $this->getJson("/api/parties/{$partyId}/account?date_from=2020-01-01&date_to=2030-12-31&scope=all")
            ->assertOk()
            ->json('positions');

        return [
            'customer' => (float) $positions['customer'],
            'supplier' => (float) $positions['supplier'],
            'net' => (float) $positions['net'],
            'customer_advance' => (float) $positions['customer_advance'],
            'supplier_advance' => (float) $positions['supplier_advance'],
        ];
    }

    /**
     * @return array{customer_position: float, supplier_position: float}
     */
    private function listedBalance(int $partyId): array
    {
        $rows = $this->getJson('/api/parties?status=active&per_page=100')->assertOk()->json('data');

        foreach ($rows as $row) {
            if ((int) $row['id'] === $partyId) {
                return [
                    'customer_position' => (float) $row['balance_summary']['customer_position'],
                    'supplier_position' => (float) $row['balance_summary']['supplier_position'],
                ];
            }
        }

        $this->fail("Party {$partyId} missing from the party list");
    }

    /** @param list<string>|null $roles */
    private function party(string $role, ?array $roles = null): int
    {
        $this->partyCounter++;

        return (int) $this->postJson('/api/parties', [
            'type' => 'company',
            'company_name' => 'Ledger Party '.$this->partyCounter,
            'roles' => $roles ?? [$role],
        ])->assertCreated()->json('data.id');
    }

    private function draftInvoice(string $kind, int $partyId, string $price, string $date = '2026-09-20'): int
    {
        return (int) $this->postJson('/api/finance/documents', $this->invoicePayload($kind, $partyId, $price, $date))
            ->assertCreated()->json('data.id');
    }

    private function issue(int $documentId): void
    {
        $this->postJson("/api/finance/documents/{$documentId}/issue", ['acknowledge_warnings' => true])->assertOk();
    }

    private function issuedInvoice(string $kind, int $partyId, string $price, string $date = '2026-09-20'): int
    {
        $id = $this->draftInvoice($kind, $partyId, $price, $date);
        $this->issue($id);

        return $id;
    }

    private function correctInvoice(int $documentId, int $partyId, string $newPrice): int
    {
        $draft = $this->postJson("/api/finance/documents/{$documentId}/correct", ['reason' => 'Price fix'])
            ->assertCreated()->json('data');

        $kind = (string) $draft['kind'];
        $this->patchJson('/api/finance/documents/'.$draft['id'], $this->invoicePayload($kind, $partyId, $newPrice, substr((string) $draft['issue_date'], 0, 10)))
            ->assertOk();
        $this->issue((int) $draft['id']);

        return (int) $draft['id'];
    }

    private function draftReceipt(int $partyId, string $amount, int $invoiceId, string $date = '2026-09-21'): int
    {
        return (int) $this->postJson('/api/finance/cash-movements', $this->receiptPayload($partyId, $amount, $invoiceId, $date))
            ->assertCreated()->json('data.id');
    }

    private function postedReceipt(int $partyId, string $amount, int $invoiceId, string $date = '2026-09-21'): int
    {
        $id = $this->draftReceipt($partyId, $amount, $invoiceId, $date);
        $this->postJson("/api/finance/cash-movements/{$id}/post", ['acknowledge_duplicate' => true])->assertOk();

        return $id;
    }

    private function postedPayment(int $partyId, string $amount, int $invoiceId): int
    {
        $id = (int) $this->postJson('/api/finance/cash-movements', $this->paymentPayload($partyId, $amount, $invoiceId))
            ->assertCreated()->json('data.id');
        $this->postJson("/api/finance/cash-movements/{$id}/post", ['acknowledge_duplicate' => true])->assertOk();

        return $id;
    }

    /** @return array<string, mixed> */
    private function receiptPayload(int $partyId, string $amount, int $invoiceId, string $date = '2026-09-21'): array
    {
        return [
            'direction' => 'incoming',
            'party_id' => $partyId,
            'category' => 'customer_receipt',
            'amount' => $amount,
            'currency' => 'ILS',
            'movement_date' => $date,
            'method' => 'cash',
            'allocations' => [['financial_document_id' => $invoiceId, 'amount' => $amount]],
        ];
    }

    /** @return array<string, mixed> */
    private function paymentPayload(int $partyId, string $amount, int $invoiceId): array
    {
        return [
            'direction' => 'outgoing',
            'party_id' => $partyId,
            'category' => 'supplier_payment',
            'amount' => $amount,
            'currency' => 'ILS',
            'movement_date' => '2026-09-21',
            'method' => 'cash',
            'allocations' => [['financial_document_id' => $invoiceId, 'amount' => $amount]],
        ];
    }

    /** @return array<string, mixed> */
    private function invoicePayload(string $kind, int $partyId, string $price, string $date): array
    {
        return [
            'kind' => $kind,
            'party_id' => $partyId,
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
        ];
    }
}
