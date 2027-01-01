<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\AccountingPeriodEvent;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A closed month is frozen. Closing needs a clean review (or an explicit
 * acknowledgement), reopening needs a reason, and only an owner or admin can do either.
 */
class AccountingPeriodTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15 10:00:00');

        $this->owner = User::factory()->create();
        $this->organization = Organization::create(['name' => 'Period workspace']);
        $this->organization->users()->attach($this->owner->id, ['role' => 'owner']);

        $this->actingAs($this->owner)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);

        $this->customer = (int) $this->postJson('/api/parties', [
            'type' => 'company',
            'company_name' => 'Period customer',
            'roles' => ['customer'],
        ])->assertCreated()->json('data.id');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_clean_month_closes_and_then_refuses_new_and_cancelled_documents(): void
    {
        $invoice = $this->issuedInvoice('2026-09-20');

        $this->getJson('/api/accounting-periods/2026-09')->assertOk()->assertJsonPath('data.ready', true);
        $this->postJson('/api/accounting-periods/2026-09/close')->assertOk()->assertJsonPath('data.closed', true);

        $draft = $this->draftInvoice('2026-09-25');
        $this->postJson("/api/finance/documents/{$draft}/issue", ['acknowledge_warnings' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('period');

        $this->postJson("/api/finance/documents/{$invoice}/void", ['reason' => 'Late change'])
            ->assertUnprocessable()->assertJsonValidationErrors('period');

        $this->issuedInvoice('2026-10-02');
        $this->assertDatabaseHas('financial_documents', ['id' => $invoice, 'status' => 'issued']);
    }

    public function test_reopening_needs_a_reason_and_makes_the_month_editable_again(): void
    {
        $invoice = $this->issuedInvoice('2026-09-20');
        $this->postJson('/api/accounting-periods/2026-09/close')->assertOk();

        $this->postJson('/api/accounting-periods/2026-09/reopen', [])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->postJson('/api/accounting-periods/2026-09/reopen', ['reason' => 'Supplier sent a late credit'])->assertOk()->assertJsonPath('data.closed', false);
        $this->assertSame(['closed', 'reopened'], AccountingPeriodEvent::query()->orderBy('id')->pluck('action')->all());
        $this->assertSame('Supplier sent a late credit', AccountingPeriodEvent::query()->where('action', 'reopened')->value('reason'));

        $this->postJson("/api/finance/documents/{$invoice}/void", ['reason' => 'Now allowed'])->assertOk();
    }

    public function test_open_items_block_the_close_until_they_are_acknowledged(): void
    {
        $this->issuedInvoice('2026-09-20');

        app(TenantContext::class)->set($this->organization, OrganizationRole::Owner);
        LedgerEntry::query()->delete();

        $review = $this->getJson('/api/accounting-periods/2026-09')->assertOk()->json('data');
        $this->assertFalse($review['ready']);
        $this->assertSame(1, $review['unposted_count']);

        $this->postJson('/api/accounting-periods/2026-09/close')->assertUnprocessable()->assertJsonValidationErrors('review');
        $this->postJson('/api/accounting-periods/2026-09/close', ['acknowledge_open_items' => true])->assertOk()->assertJsonPath('data.closed', true);
    }

    public function test_unavailable_multicurrency_reconciliation_does_not_mark_month_ready(): void
    {
        $this->issuedInvoice('2026-09-20');
        // New invoices use the workspace currency; older posted records retain their currency.
        $this->patchJson('/api/workspace-settings', ['currency' => 'USD', 'reminder_days' => 3])->assertOk();
        $this->issuedInvoice('2026-09-21', 'USD');
        $this->patchJson('/api/workspace-settings', ['currency' => 'ILS', 'reminder_days' => 3])->assertOk();

        $this->getJson('/api/accounting-periods/2026-09')->assertOk()
            ->assertJsonPath('data.ready', false)
            ->assertJsonPath('data.reconciliation_unavailable_reason', 'multiple_currencies')
            ->assertJsonPath('data.receivables.difference', null)
            ->assertJsonPath('data.payables.matches', false);
        $this->postJson('/api/accounting-periods/2026-09/close')->assertUnprocessable()->assertJsonValidationErrors('review');
    }

    public function test_the_current_month_cannot_be_closed(): void
    {
        $this->postJson('/api/accounting-periods/2026-12/close', ['acknowledge_open_items' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('month');
    }

    public function test_only_an_owner_or_admin_can_close_or_reopen(): void
    {
        $manager = User::factory()->create();
        $this->organization->users()->attach($manager->id, ['role' => 'manager']);

        $this->actingAs($manager)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);

        $this->getJson('/api/accounting-periods')->assertOk()->assertJsonPath('data.can_manage', false);
        $this->postJson('/api/accounting-years/2025/close', ['confirm_year' => 2025])->assertForbidden();
        $this->postJson('/api/fixed-assets/depreciation', [])->assertForbidden();
        $this->postJson('/api/accounting-periods/2026-09/close', ['acknowledge_open_items' => true])->assertForbidden();
        $this->postJson('/api/accounting-periods/2026-09/reopen', ['reason' => 'Because I can'])->assertForbidden();
    }

    public function test_depreciation_is_balanced_idempotent_and_required_before_closing(): void
    {
        $asset = ['code' => 'M-1', 'name' => 'Machine', 'starts_on' => '2025-10', 'cost' => 110, 'residual' => 10, 'months' => 3];
        $this->postJson('/api/fixed-assets', [...$asset, 'residual' => 111])->assertUnprocessable();
        $this->postJson('/api/fixed-assets', $asset)->assertCreated();
        $this->postJson('/api/fixed-assets', $asset)->assertUnprocessable();
        $this->getJson('/api/fixed-assets?through=2025-11')->assertOk()->assertJsonPath('data.0.due', 66.67);
        $this->getJson('/api/accounting-periods/2025-10')->assertOk()
            ->assertJsonPath('data.ready', false)->assertJsonPath('data.pending_assets', 1);
        $this->postJson('/api/accounting-periods/2025-10/close', ['acknowledge_open_items' => true])->assertUnprocessable();
        $this->postJson('/api/accounting-years/2025/close', ['confirm_year' => 2025])->assertUnprocessable();
        $this->assertDatabaseCount('accounting_periods', 0);
        $this->postJson('/api/fixed-assets/depreciation', ['through' => '2026-12', 'confirm' => true])->assertUnprocessable();
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/fixed-assets/depreciation', ['through' => '2025-12', 'confirm' => true])
                ->assertOk()->assertJsonPath('data.0.book_value', 10)->assertJsonPath('data.0.due', 0);
        }
        $this->assertDatabaseCount('ledger_entries', 3);
        $this->getJson('/api/reports/ledger/income-statement?from=2025-01-01&to=2025-12-31')->assertOk()->assertJsonPath('data.net_profit', -100);
        $this->getJson('/api/reports/income-statement?from=2025-01-01&to=2025-12-31')->assertOk()->assertJsonPath('data.totals.net_profit', -100);
        $this->getJson('/api/reports/ledger/balance-sheet?from=2025-01-01&to=2025-12-31')->assertOk()->assertJsonPath('data.balanced', true);
    }

    public function test_year_close_preserves_balances_and_reopening_one_month_reopens_the_year(): void
    {
        $this->issuedInvoice('2025-08-05');
        $this->getJson('/api/accounting-years/2026')->assertUnprocessable();
        $this->postJson('/api/accounting-years/2025/close', [])->assertUnprocessable();
        $this->getJson('/api/accounting-years/2025')->assertOk()->assertJsonCount(12, 'data.months')->assertJsonPath('data.ready', true);
        $before = DB::table('ledger_entries')->count();
        $this->postJson('/api/accounting-years/2025/close', ['confirm_year' => 2025])->assertOk()->assertJsonPath('data.closed', true);
        $this->assertDatabaseCount('ledger_entries', $before);
        $this->assertDatabaseCount('accounting_period_events', 12);
        $this->postJson('/api/accounting-years/2025/close', ['confirm_year' => 2025])->assertUnprocessable();
        $this->postJson('/api/accounting-periods/2025-08/reopen', ['reason' => 'Correction requested'])->assertOk();
        $this->getJson('/api/accounting-years/2025')->assertJsonPath('data.closed', false);
    }

    private function draftInvoice(string $date, string $currency = 'ILS'): int
    {
        return (int) $this->postJson('/api/finance/documents', [
            'kind' => 'sale_invoice',
            'party_id' => $this->customer,
            'issue_date' => $date,
            'due_date' => $date,
            'activity_type' => 'services',
            'market_type' => 'local',
            'currency' => $currency,
            'exchange_rate' => '1',
            'shipping_total' => '0',
            'lines' => [[
                'description' => 'Service',
                'quantity' => '1',
                'unit' => 'service',
                'unit_price' => '100',
                'discount_percent' => '0',
                'tax_rate' => '0',
                'affects_inventory' => false,
            ]],
        ])->assertCreated()->assertJsonPath('data.currency', $currency)->json('data.id');
    }

    private function issuedInvoice(string $date, string $currency = 'ILS'): int
    {
        $id = $this->draftInvoice($date, $currency);
        $this->postJson("/api/finance/documents/{$id}/issue", ['acknowledge_warnings' => true])->assertOk();

        return $id;
    }
}
