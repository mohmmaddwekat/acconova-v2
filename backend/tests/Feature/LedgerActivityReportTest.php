<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LedgerActivityReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_equity_and_account_activity_reconcile_with_posted_entries_by_currency_and_period(): void
    {
        [$owner, $organization] = $this->workspace('Factory');
        $this->entry($organization, '2026-01-01', 'ILS', 'OPEN', '1000', '3000', 1000);
        $this->entry($organization, '2026-02-01', 'ILS', 'CAPITAL', '1000', '3010', 300);
        $this->entry($organization, '2026-02-02', 'ILS', 'SALE', '1100', '4000', 150);
        $this->entry($organization, '2026-02-02', 'ILS', 'COST', '5000', '1200', 50);
        $this->entry($organization, '2026-02-03', 'ILS', 'DISTRIBUTION', '3100', '2300', 20);
        $this->entry($organization, '2026-02-28', 'ILS', 'PAYMENT', '5100', '1000', 30);
        $this->entry($organization, '2026-03-01', 'ILS', 'AFTER', '1000', '3010', 900);
        $this->entry($organization, '2026-02-28', 'USD', 'USD-CAPITAL', '1000', '3010', 40);
        $this->entry($organization, '2026-02-28', 'USD', 'USD-REVERSAL', '3010', '1000', 40);
        $other = Organization::create(['name' => 'Other organization']);
        $this->entry($other, '2026-02-02', 'ILS', 'FOREIGN', '1000', '3010', 9999);

        $query = '?from=2026-02-01&to=2026-02-28';
        $equity = $this->getJson('/api/reports/ledger-activity/equity'.$query)->assertOk()->assertJsonCount(2, 'data.currencies');
        $this->assertEquals(1000, $equity->json('data.currencies.0.opening'));
        $this->assertEquals(350, $equity->json('data.currencies.0.movement'));
        $this->assertEquals(1350, $equity->json('data.currencies.0.closing'));
        $this->assertEquals(70, $equity->json('data.currencies.0.accounts.3.movement'));
        $this->assertEquals(0, $equity->json('data.currencies.1.closing'));

        $daily = $this->getJson('/api/reports/ledger-activity/daily'.$query.'&account=1000')->assertOk()->assertJsonCount(2, 'data.currencies');
        $daily->assertJsonPath('data.currencies.0.currency', 'ILS')->assertJsonCount(2, 'data.currencies.0.days');
        $this->assertEquals(1000, $daily->json('data.currencies.0.opening'));
        $this->assertEquals(300, $daily->json('data.currencies.0.debit'));
        $this->assertEquals(30, $daily->json('data.currencies.0.credit'));
        $this->assertEquals(1270, $daily->json('data.currencies.0.closing'));
        $daily->assertJsonPath('data.currencies.0.days.1.day', '2026-02-28');
        $this->getJson('/api/reports/ledger-activity/entries?account=1000&currency=ILS&day=2026-02-28')
            ->assertOk()->assertJsonCount(1, 'data.lines')->assertJsonPath('data.lines.0.reference', 'PAYMENT');
        $this->getJson('/api/reports/ledger-activity/daily'.$query.'&account=not-an-account')->assertUnprocessable();

        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson('/api/reports/ledger-activity/equity'.$query)->assertForbidden();
        $this->getJson('/api/reports/ledger-activity/entries?account=1000&currency=ILS&day=2026-02-28')->assertForbidden();
    }

    private function workspace(string $name): array
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => $name]);
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        return [$owner, $organization];
    }

    private function entry(Organization $organization, string $day, string $currency, string $reference, string $debit, string $credit, int $amount): void
    {
        $id = DB::table('ledger_entries')->insertGetId([
            'organization_id' => $organization->id, 'source_type' => 'synthetic', 'source_id' => DB::table('ledger_entries')->count() + 1,
            'event' => 'posted', 'entry_date' => $day, 'currency' => $currency, 'reference' => $reference,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ledger_lines')->insert([
            ['entry_id' => $id, 'account_code' => $debit, 'debit' => $amount, 'credit' => 0],
            ['entry_id' => $id, 'account_code' => $credit, 'debit' => 0, 'credit' => $amount],
        ]);
    }
}
