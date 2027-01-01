<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ActualCashFlowReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_evidence_dates_classification_currencies_exclusions_and_no_double_counting(): void
    {
        [$owner, $org] = $this->workspace();
        $this->movement($org, 'CASH', 100, ['category' => 'customer_receipt']);
        $this->movement($org, 'RENT', 20, ['direction' => 'outgoing', 'category' => 'rent']);
        $this->movement($org, 'ASSET', 30, ['direction' => 'outgoing', 'category' => 'asset_purchase']);
        $this->movement($org, 'LOAN', 40, ['category' => 'loan', 'currency' => 'USD']);
        $this->movement($org, 'AMBIGUOUS', 5, ['direction' => 'outgoing', 'category' => 'supplier_payment']);
        $old = $this->movement($org, 'SETTLED', 60, ['method' => 'check', 'check_status' => 'cleared', 'movement_date' => '2026-01-31']);
        $this->mark($org, $owner, $old, 'bank', '2026-02-28');
        $this->bank($org, $owner, $old, 60);
        $bank = $this->movement($org, 'BANK', 15, ['method' => 'bank_transfer', 'direction' => 'outgoing', 'category' => 'utilities']);
        $this->bank($org, $owner, $bank, -15);
        $cashMark = $this->movement($org, 'OTHER', 25, ['method' => 'other']);
        $this->mark($org, $owner, $cashMark, 'cash', '2026-02-28');
        $this->movement($org, 'UNVERIFIED', 99, ['method' => 'bank_transfer']);
        $pending = $this->movement($org, 'PENDING', 70, ['method' => 'check', 'check_status' => 'pending']);
        $this->bank($org, $owner, $pending, 70);
        $this->movement($org, 'BOUNCED', 80, ['method' => 'check', 'check_status' => 'bounced']);
        $this->movement($org, 'ENDORSED', 70, ['method' => 'check', 'direction' => 'outgoing', 'check_status' => 'cleared', 'method_details' => json_encode(['endorsed_movement_id' => $pending])]);
        $conflict = $this->movement($org, 'CONFLICT', 88, ['method' => 'bank_transfer']);
        $this->bank($org, $owner, $conflict, 89);
        $paired = $this->movement($org, 'PAIRED', 44, ['direction' => 'outgoing']);
        $this->mark($org, $owner, $paired, 'noncash', '2026-02-28', $pending);
        $void = $this->movement($org, 'VOID-MARK', 12, ['method' => 'other']);
        $this->mark($org, $owner, $void, 'cash', '2026-02-28');
        DB::table('cash_settlement_confirmations')->where('cash_movement_id', $void)->update(['voided_at' => now()]);
        $this->movement($org, 'DRAFT', 999, ['status' => 'draft']);
        $reversed = $this->movement($org, 'REVERSED', 999, ['status' => 'reversed']);
        $this->movement($org, 'REVERSAL', 999, ['reversal_of_id' => $reversed]);
        $this->movement($org, 'AFTER', 999, ['movement_date' => '2026-03-01']);
        $this->bank($org, $owner, null, -500);
        $foreign = Organization::create(['name' => 'Foreign factory']);
        $this->movement($foreign, 'FOREIGN', 9999);
        $this->bank($foreign, $owner, null, 9999);

        $query = '?from=2026-02-01&to=2026-02-28';
        $data = $this->getJson('/api/reports/actual-cash-flow'.$query)->assertOk()->assertJsonCount(2, 'data.totals')->json('data');
        $this->getJson('/api/reports/actual-cash-flow'.$query.'&category=rent')->assertOk()
            ->assertJsonCount(1, 'data.rows')->assertJsonPath('data.categories.0.outgoing', 20);
        $this->getJson('/api/reports/actual-cash-flow'.$query.'&page=2')->assertOk()
            ->assertJsonCount(0, 'data.rows')->assertJsonCount(2, 'data.totals');
        $ils = collect($data['totals'])->firstWhere('currency', 'ILS');
        $this->assertEquals(185, $ils['incoming']);
        $this->assertEquals(70, $ils['outgoing']);
        $this->assertEquals(115, $ils['net']);
        $this->assertEquals(40, collect($data['totals'])->firstWhere('currency', 'USD')['net']);
        $rows = collect($data['rows'])->keyBy('number');
        $this->assertSame('matched_and_confirmed', $rows['SETTLED']['evidence']);
        $this->assertSame('2026-02-28', $rows['SETTLED']['date']);
        $this->assertSame('investing', $rows['ASSET']['class']);
        $this->assertSame('financing', $rows['LOAN']['class']);
        $this->assertSame('unclassified', $rows['AMBIGUOUS']['class']);
        foreach (['UNVERIFIED', 'PENDING', 'BOUNCED', 'ENDORSED', 'CONFLICT', 'PAIRED', 'VOID-MARK'] as $key) {
            $this->assertNull($rows[$key]['evidence']);
            $this->assertNotNull($rows[$key]['excluded_reason']);
        }
        foreach (['DRAFT', 'REVERSED', 'REVERSAL', 'AFTER', 'FOREIGN'] as $key) {
            $this->assertFalse($rows->has($key));
        }
        $this->assertEquals(500, $data['bank_issues'][0]['outgoing']);
        $this->getJson('/api/reports/actual-cash-flow'.$query.'&currency=USD')->assertOk()->assertJsonCount(1, 'data.rows');
        $this->getJson('/api/reports/actual-cash-flow'.$query.'&branch=Other')->assertOk()->assertJsonCount(0, 'data.rows');
        $this->getJson('/api/reports/actual-cash-flow?from=2026-03-02&to=2026-03-01')->assertUnprocessable();

        $this->movement($org, '=CSV', 3);
        $csv = $this->get('/api/reports/actual-cash-flow/export'.$query)->assertOk()->assertDownload()->streamedContent();
        $this->assertStringContainsString("'=CSV", $csv);
        $this->assertStringNotContainsString('FOREIGN', $csv);

        $employee = User::factory()->create();
        $org->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $org->id]);
        $this->getJson('/api/reports/actual-cash-flow'.$query)->assertForbidden();
        $this->get('/api/reports/actual-cash-flow/export'.$query)->assertForbidden();
    }

    private function workspace(): array
    {
        $owner = User::factory()->create();
        $org = Organization::create(['name' => 'Factory']);
        $org->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $org->id]);

        return [$owner, $org];
    }

    private function movement(Organization $org, string $number, int $amount, array $overrides = []): int
    {
        return DB::table('cash_movements')->insertGetId([
            'organization_id' => $org->id, 'number' => $number, 'amount' => $amount,
            'currency' => 'ILS', 'direction' => 'incoming', 'category' => 'customer_receipt', 'method' => 'cash',
            'status' => 'posted', 'movement_date' => '2026-02-28', 'branch_label' => 'Factory',
            'created_at' => now(), 'updated_at' => now(), ...$overrides,
        ]);
    }

    private function mark(Organization $org, User $owner, int $movement, string $destination, string $date, ?int $pair = null): void
    {
        DB::table('cash_settlement_confirmations')->insert([
            'organization_id' => $org->id, 'cash_movement_id' => $movement, 'paired_movement_id' => $pair,
            'destination' => $destination, 'settled_on' => $date, 'created_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function bank(Organization $org, User $owner, ?int $movement, int $amount): void
    {
        DB::table('bank_statement_lines')->insert([
            'organization_id' => $org->id, 'transaction_date' => '2026-02-28', 'description' => 'Synthetic', 'amount' => $amount,
            'currency' => 'ILS', 'matched_cash_movement_id' => $movement, 'status' => $movement ? 'matched' : 'unmatched',
            'imported_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
