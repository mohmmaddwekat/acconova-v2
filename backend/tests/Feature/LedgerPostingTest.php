<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\FinancialDocument;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\User;
use App\Services\Finance\LedgerPostingService;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The general ledger follows invoices and payments without touching them: every
 * step of a document's life must leave a balanced ledger that agrees with the
 * customer and supplier balances the workspace already shows.
 */
class LedgerPostingTest extends TestCase
{
    use RefreshDatabase;

    private int $partyCounter = 0;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Ledger workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);

        $this->organization = $organization;
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $this->actingAs($user)->withSession([
            OrganizationAccess::SESSION_KEY => $organization->id,
        ]);
    }

    public function test_a_sales_invoice_and_its_receipt_post_and_reverse_cleanly(): void
    {
        $customer = $this->party('customer');
        $invoice = $this->issuedInvoice('sale_invoice', $customer, '100');

        $this->assertAccount('1100', 100, 0);
        $this->assertAccount('4000', 0, 100);
        $this->assertReconciled();

        $receipt = $this->postedReceipt($customer, '60', $invoice);
        $this->assertAccount('1000', 60, 0);
        $this->assertAccount('1100', 100, 60);
        $this->assertReconciled();

        $this->postJson("/api/finance/cash-movements/{$receipt}/reverse", ['reason' => 'Wrong customer'])->assertSuccessful();
        $this->assertAccount('1000', 60, 60);
        $this->assertReconciled();

        $this->postJson("/api/finance/documents/{$invoice}/void", ['reason' => 'Entered by mistake'])->assertOk();
        $this->assertAccount('1100', 160, 160);
        $this->assertReconciled();
    }

    public function test_a_corrected_invoice_replaces_the_old_entry_instead_of_adding_to_it(): void
    {
        $customer = $this->party('customer');
        $original = $this->issuedInvoice('sale_invoice', $customer, '100');
        $this->correctInvoice($original, $customer, '80');

        $trial = $this->trialBalance();
        $this->assertSame(80.0, $this->closing($trial, '1100'));
        $this->assertTrue($trial['balanced']);
        $this->assertReconciled();
    }

    public function test_a_purchase_invoice_and_payment_reconcile_with_the_supplier_balance(): void
    {
        $supplier = $this->party('supplier');
        $invoice = $this->issuedInvoice('purchase_invoice', $supplier, '250');
        $this->assertReconciled();

        $this->postedPayment($supplier, '100', $invoice);

        $trial = $this->trialBalance();
        $this->assertSame(-150.0, $this->closing($trial, '2000'));
        $this->assertTrue($trial['balanced']);
        $this->assertReconciled();
    }

    public function test_a_draft_invoice_is_not_posted_and_syncing_twice_changes_nothing(): void
    {
        $customer = $this->party('customer');
        $draft = $this->draftInvoice('sale_invoice', $customer, '100');

        $this->useTenant();
        $this->assertSame(0, LedgerEntry::query()->count());

        $this->issue($draft);
        $this->useTenant();
        $entries = LedgerEntry::query()->count();
        $this->assertGreaterThan(0, $entries);

        $document = FinancialDocument::query()->findOrFail($draft);
        $this->assertNull(app(LedgerPostingService::class)->sync($document));
        $this->assertSame($entries, LedgerEntry::query()->count());
    }

    public function test_a_missed_posting_shows_up_in_the_reconciliation_and_backfill_repairs_it(): void
    {
        $customer = $this->party('customer');
        $invoice = $this->issuedInvoice('sale_invoice', $customer, '100');

        $this->useTenant();
        LedgerEntry::query()->delete();

        $reconciliation = $this->getJson('/api/reports/ledger/reconciliation?to=2026-12-31')->assertOk()->json('data.receivables');
        $this->assertFalse($reconciliation['matches']);
        $this->assertSame(-100.0, (float) $reconciliation['difference']);
        $this->assertSame($invoice, $reconciliation['differences'][0]['causes'][0]['source_id']);

        $this->artisan('app:backfill-ledger')->assertSuccessful();
        $this->useTenant();
        $this->assertSame(0, LedgerEntry::query()->count(), 'A dry run writes nothing');

        $this->artisan('app:backfill-ledger --apply')->assertSuccessful();
        app(TenantContext::class)->set($this->organization, OrganizationRole::Owner);
        $this->assertReconciled();
    }

    public function test_reconciliation_only_lists_amounts_affecting_the_selected_account_and_cutoff(): void
    {
        $party = (int) $this->postJson('/api/parties', [
            'type' => 'company',
            'company_name' => 'Dual role',
            'roles' => ['customer', 'supplier'],
        ])->assertCreated()->json('data.id');
        $sale = $this->issuedInvoice('sale_invoice', $party, '100', '2026-09-01');
        $purchase = $this->issuedInvoice('purchase_invoice', $party, '40', '2026-09-02');
        $this->issuedInvoice('sale_invoice', $party, '300', '2026-10-01');

        $this->useTenant();
        LedgerEntry::query()->delete();

        $data = $this->getJson('/api/reports/ledger/reconciliation?to=2026-09-30')->assertOk()->json('data');
        $receivables = $data['receivables']['differences'][0]['causes'];
        $payables = $data['payables']['differences'][0]['causes'];

        $this->assertCount(1, $receivables);
        $this->assertSame($sale, $receivables[0]['source_id']);
        $this->assertEquals(100, $receivables[0]['amount']);
        $this->assertSame('2026-09-01', $receivables[0]['date']);
        $this->assertCount(1, $payables);
        $this->assertSame($purchase, $payables[0]['source_id']);
        $this->assertEquals(40, $payables[0]['amount']);
        $this->useTenant();
        $this->assertSame(0, LedgerEntry::query()->count());
    }

    public function test_an_opening_balance_posts_against_equity_and_hides_older_invoices(): void
    {
        $customer = $this->party('customer');
        $this->issuedInvoice('sale_invoice', $customer, '100', '2026-01-10');

        $this->patchJson("/api/parties/{$customer}/opening-balances", [
            'customer' => ['amount' => '500', 'as_of_date' => '2026-03-01'],
        ])->assertSuccessful();

        $trial = $this->trialBalance();
        $this->assertSame(500.0, $this->closing($trial, '1100'), 'The January invoice is already inside the carried balance');
        $this->assertSame(-500.0, $this->closing($trial, '3000'));
        $this->assertReconciled();
    }

    private function useTenant(): void
    {
        app(TenantContext::class)->set($this->organization, OrganizationRole::Owner);
    }

    /** @return array<string, mixed> */
    private function trialBalance(): array
    {
        return $this->getJson('/api/reports/ledger/trial-balance?from=2026-01-01&to=2026-12-31')->assertOk()->json('data');
    }

    /** @param array<string, mixed> $trial */
    private function closing(array $trial, string $account): float
    {
        foreach ($trial['accounts'] as $row) {
            if ($row['code'] === $account) {
                return (float) $row['closing'];
            }
        }

        return 0.0;
    }

    private function assertAccount(string $account, float $debit, float $credit): void
    {
        $row = collect($this->trialBalance()['accounts'])->firstWhere('code', $account);

        $this->assertNotNull($row, "Account {$account} has no activity");
        $this->assertEqualsWithDelta($debit, (float) $row['debit'], 0.0001, "Account {$account} debit");
        $this->assertEqualsWithDelta($credit, (float) $row['credit'], 0.0001, "Account {$account} credit");
    }

    private function assertReconciled(): void
    {
        $data = $this->getJson('/api/reports/ledger/reconciliation?to=2026-12-31')->assertOk()->json('data');

        $this->assertTrue($data['receivables']['matches'], 'Receivables differ: '.json_encode($data['receivables']['differences']));
        $this->assertTrue($data['payables']['matches'], 'Payables differ: '.json_encode($data['payables']['differences']));
        $this->assertTrue($this->trialBalance()['balanced'], 'The trial balance must balance');
    }

    private function party(string $role): int
    {
        $this->partyCounter++;

        return (int) $this->postJson('/api/parties', [
            'type' => 'company',
            'company_name' => 'Ledger Party '.$this->partyCounter,
            'roles' => [$role],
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

        $this->patchJson('/api/finance/documents/'.$draft['id'], $this->invoicePayload((string) $draft['kind'], $partyId, $newPrice, substr((string) $draft['issue_date'], 0, 10)))
            ->assertOk();
        $this->issue((int) $draft['id']);

        return (int) $draft['id'];
    }

    private function postedReceipt(int $partyId, string $amount, int $invoiceId): int
    {
        return $this->postedMovement('incoming', 'customer_receipt', $partyId, $amount, $invoiceId);
    }

    private function postedPayment(int $partyId, string $amount, int $invoiceId): int
    {
        return $this->postedMovement('outgoing', 'supplier_payment', $partyId, $amount, $invoiceId);
    }

    private function postedMovement(string $direction, string $category, int $partyId, string $amount, int $invoiceId): int
    {
        $id = (int) $this->postJson('/api/finance/cash-movements', [
            'direction' => $direction,
            'party_id' => $partyId,
            'category' => $category,
            'amount' => $amount,
            'currency' => 'ILS',
            'movement_date' => '2026-09-21',
            'method' => 'cash',
            'allocations' => [['financial_document_id' => $invoiceId, 'amount' => $amount]],
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/finance/cash-movements/{$id}/post", ['acknowledge_duplicate' => true])->assertOk();

        return $id;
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
