<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pins the bank statement import, filters, ignore action and guards that the
 * workflow test does not exercise.
 */
class BankReconciliationEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::factory()->create();
        $this->organization = Organization::create(['name' => 'Bank Co']);
        $this->organization->users()->attach($this->owner->id, ['role' => 'owner']);
        $this->actingAs($this->owner)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $reference, string $amount = '120', string $date = '2026-09-21'): array
    {
        return ['bank_account_label' => ' Main ', 'transaction_date' => $date, 'description' => ' Row '.$reference.' ', 'reference' => $reference, 'amount' => $amount, 'currency' => 'ils'];
    }

    public function test_import_trims_skips_duplicates_and_validates(): void
    {
        $rows = [$this->row('A'), $this->row('B', '-40')];
        $rows[0]['currency'] = 'ILS';
        $rows[1]['currency'] = 'ILS';

        $this->postJson('/api/bank-reconciliation/import', ['lines' => $rows])->assertCreated()->assertJsonPath('data.inserted', 2)->assertJsonPath('data.skipped_duplicates', 0);
        $this->postJson('/api/bank-reconciliation/import', ['lines' => [$rows[0], ['currency' => 'ILS'] + $this->row('C')]])
            ->assertCreated()->assertJsonPath('data.inserted', 1)->assertJsonPath('data.skipped_duplicates', 1);

        $stored = DB::table('bank_statement_lines')->where('reference', 'A')->first();
        $this->assertSame('Row A', $stored->description);
        $this->assertSame('Main', $stored->bank_account_label);
        $this->assertSame($this->owner->id, (int) $stored->imported_by);

        $this->postJson('/api/bank-reconciliation/import', ['lines' => []])->assertStatus(422);
        $this->postJson('/api/bank-reconciliation/import', ['lines' => [$this->row('Z')]])->assertStatus(422)->assertJsonValidationErrors('lines.0.currency');
    }

    public function test_lines_can_be_ignored_filtered_and_counted(): void
    {
        $rows = array_map(fn (string $ref): array => ['currency' => 'ILS'] + $this->row($ref), ['A', 'B', 'C']);
        $this->postJson('/api/bank-reconciliation/import', ['lines' => $rows])->assertCreated();
        $first = DB::table('bank_statement_lines')->where('reference', 'A')->value('id');

        $this->postJson("/api/bank-reconciliation/{$first}/ignore")->assertOk()->assertExactJson(['ok' => true]);

        $this->assertSame('ignored', DB::table('bank_statement_lines')->find($first)->status);
        $unmatched = $this->getJson('/api/bank-reconciliation')->assertOk();
        $this->assertCount(2, $unmatched->json('data'));
        $this->assertSame(['unmatched' => 2, 'matched' => 0, 'ignored' => 1], $unmatched->json('summary'));
        $this->assertCount(1, $this->getJson('/api/bank-reconciliation?status=ignored')->json('data'));
        $this->assertCount(3, $this->getJson('/api/bank-reconciliation?status=all')->json('data'));
        $this->getJson('/api/bank-reconciliation?status=weird')->assertStatus(422);
    }

    public function test_matching_rules_and_workspace_isolation(): void
    {
        $this->postJson('/api/bank-reconciliation/import', ['lines' => [['currency' => 'ILS'] + $this->row('A', '250')]])->assertCreated();
        $line = DB::table('bank_statement_lines')->value('id');

        $movement = $this->postJson('/api/finance/cash-movements', ['direction' => 'outgoing', 'category' => 'maintenance', 'amount' => '250', 'currency' => 'ILS', 'movement_date' => '2026-09-21', 'method' => 'cash', 'allocations' => []])->assertCreated()->json('data.id');
        $this->postJson("/api/bank-reconciliation/{$line}/match", ['cash_movement_id' => $movement])->assertNotFound();
        $this->postJson("/api/finance/cash-movements/{$movement}/post")->assertOk();
        $this->postJson("/api/bank-reconciliation/{$line}/match", ['cash_movement_id' => $movement])->assertStatus(422);
        $this->postJson("/api/bank-reconciliation/{$line}/match", [])->assertStatus(422)->assertJsonValidationErrors('cash_movement_id');
        $this->getJson("/api/bank-reconciliation/{$line}/candidates?search=zzz")->assertOk()->assertJsonPath('data', []);

        $stranger = User::factory()->create();
        $foreign = Organization::create(['name' => 'Other Co']);
        $foreign->users()->attach($stranger->id, ['role' => 'owner']);
        $this->actingAs($stranger)->withSession([OrganizationAccess::SESSION_KEY => $foreign->id]);
        $this->postJson("/api/bank-reconciliation/{$line}/ignore")->assertNotFound();
        $this->getJson("/api/bank-reconciliation/{$line}/candidates")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/bank-reconciliation?status=all')->json('data'));
    }
}
