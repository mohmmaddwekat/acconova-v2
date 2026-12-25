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
 * Pins partner capital / profit distribution and savings-group (جمعية) endpoints.
 */
class FinancePartnersAndSavingsEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->organization = Organization::create(['name' => 'Funds Co']);
        $this->signInAs('owner');
    }

    private function signInAs(string $role): void
    {
        $user = User::factory()->create();
        $this->organization->users()->attach($user->id, ['role' => $role]);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(int $partner, string $amount = '100', string $kind = 'capital_deposit'): array
    {
        return ['partner_id' => $partner, 'kind' => $kind, 'amount' => $amount, 'occurred_on' => now()->toDateString(), 'method' => 'cash', 'confirmed' => true];
    }

    private function partner(string $name, string $ownership, string $profit): int
    {
        return (int) $this->postJson('/api/finance/partners', ['name' => $name, 'ownership_percent' => $ownership, 'profit_percent' => $profit])->assertOk()->json('data.id');
    }

    public function test_partner_percentages_are_capped_and_partners_can_be_updated(): void
    {
        $first = $this->partner('Ali', '60', '60');
        $this->postJson('/api/finance/partners', ['name' => 'Omar', 'ownership_percent' => '50', 'profit_percent' => '10'])
            ->assertStatus(422)->assertJsonValidationErrors('ownership_percent');
        $this->postJson('/api/finance/partners', ['name' => 'Omar', 'ownership_percent' => '40', 'profit_percent' => '40.00001'])->assertStatus(422);
        $this->patchJson("/api/finance/partners/{$first}", ['name' => 'Ali H', 'ownership_percent' => '100', 'profit_percent' => '100'])->assertOk()->assertJsonPath('data.id', $first);
        $this->assertDatabaseHas('finance_partners', ['id' => $first, 'name' => 'Ali H']);
        $this->patchJson('/api/finance/partners/99999', ['name' => 'X', 'ownership_percent' => '1', 'profit_percent' => '1'])->assertNotFound();
        $this->postJson('/api/finance/partners', ['name' => 'X'])->assertStatus(422);
    }

    public function test_partner_entries_can_be_corrected_voided_and_summed(): void
    {
        $partner = $this->partner('Ali', '100', '100');

        $this->postJson('/api/finance/partners/entries', [...$this->entry($partner), 'confirmed' => false])->assertStatus(422)->assertJsonValidationErrors('confirmed');
        $this->postJson('/api/finance/partners/entries', [...$this->entry($partner), 'kind' => 'nonsense'])->assertStatus(422);
        $this->postJson('/api/finance/partners/entries', $this->entry(99999))->assertNotFound();

        $first = $this->postJson('/api/finance/partners/entries', $this->entry($partner, '500'))->assertOk()->json('data.id');
        $this->postJson('/api/finance/partners/entries', $this->entry($partner, '100', 'capital_return'))->assertOk();
        $replacement = $this->patchJson("/api/finance/partners/entries/{$first}", $this->entry($partner, '600'))->assertOk()->json('data.id');

        $this->assertNotNull(DB::table('finance_partner_entries')->find($first)->voided_at);
        $this->assertSame($first, (int) DB::table('finance_partner_entries')->find($replacement)->replaces_id);
        $this->patchJson("/api/finance/partners/entries/{$first}", $this->entry($partner, '700'))->assertNotFound();

        $from = now()->subDay()->toDateString();
        $index = $this->getJson("/api/finance/partners?from={$from}&to=".now()->toDateString())->assertOk();
        $this->assertEquals(500.0, $index->json('data.partners.0.capital'));
        $this->assertEquals(500.0, $index->json('data.period_totals.capital'));
        $this->assertTrue($index->json('data.can_manage'));
        $this->getJson('/api/finance/partners?from='.now()->addDay()->toDateString().'&to='.now()->toDateString())->assertStatus(422);

        $this->deleteJson("/api/finance/partners/entries/{$replacement}")->assertOk()->assertJsonPath('data.voided', true);
        $this->deleteJson("/api/finance/partners/entries/{$replacement}")->assertNotFound();
    }

    public function test_profit_is_distributed_by_share_and_can_be_voided(): void
    {
        $this->partner('Ali', '50', '33.3333');
        $this->partner('Omar', '50', '66.6667');
        $period = ['period_from' => now()->subDays(10)->toDateString(), 'period_to' => now()->subDays(5)->toDateString(), 'occurred_on' => now()->toDateString(), 'amount' => '100', 'confirmed' => true];

        $this->postJson('/api/finance/partners/distributions', [...$period, 'confirmed' => false])->assertStatus(422);
        $id = $this->postJson('/api/finance/partners/distributions', $period)->assertOk()->json('data.id');

        $entries = DB::table('finance_partner_entries')->where('distribution_id', $id)->orderBy('partner_id')->pluck('amount')->map(fn ($amount): float => (float) $amount)->all();
        $this->assertSame([33.33, 66.67], $entries);
        $this->postJson('/api/finance/partners/distributions', $period)->assertStatus(422)->assertJsonValidationErrors('period_from');

        $this->deleteJson("/api/finance/partners/distributions/{$id}")->assertOk();
        $this->assertSame(0, DB::table('finance_partner_entries')->where('distribution_id', $id)->whereNull('voided_at')->count());
        $this->deleteJson("/api/finance/partners/distributions/{$id}")->assertNotFound();
    }

    public function test_profit_report_and_permissions(): void
    {
        $range = 'from='.now()->subMonth()->toDateString().'&to='.now()->toDateString();
        $this->getJson("/api/finance/partners/profit?{$range}")->assertOk()->assertJsonStructure(['data' => ['net_profit', 'missing_costs']]);
        $this->getJson('/api/finance/partners/profit?from=2000-01-01&to='.now()->toDateString())->assertStatus(422);

        $this->signInAs('employee');
        $this->getJson("/api/finance/partners?{$range}")->assertForbidden();
        $this->postJson('/api/finance/partners', ['name' => 'X', 'ownership_percent' => '1', 'profit_percent' => '1'])->assertForbidden();
    }

    public function test_savings_groups_track_contributions_and_payouts(): void
    {
        $group = [
            'name' => 'Family', 'starts_on' => now()->subMonths(2)->toDateString(), 'ends_on' => now()->addMonths(10)->toDateString(),
            'installment' => '100', 'installments' => 12, 'expected_payout' => '1200',
        ];
        $this->postJson('/api/finance/savings-groups', [...$group, 'ends_on' => '2000-01-01'])->assertStatus(422)->assertJsonValidationErrors('ends_on');
        $id = $this->postJson('/api/finance/savings-groups', $group)->assertOk()->json('data.id');
        $this->patchJson("/api/finance/savings-groups/{$id}", [...$group, 'name' => 'Family 2'])->assertOk();
        $this->patchJson('/api/finance/savings-groups/99999', $group)->assertNotFound();

        $entry = ['group_id' => $id, 'kind' => 'contribution', 'amount' => '100', 'occurred_on' => now()->toDateString(), 'method' => 'cash', 'confirmed' => true];
        $this->postJson('/api/finance/savings-groups/entries', [...$entry, 'occurred_on' => now()->subYear()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('occurred_on');
        $this->postJson('/api/finance/savings-groups/entries', ['group_id' => 99999] + $entry)->assertNotFound();
        $first = $this->postJson('/api/finance/savings-groups/entries', $entry)->assertOk()->json('data.id');
        $this->postJson('/api/finance/savings-groups/entries', $entry)->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson('/api/finance/savings-groups/entries', [...$entry, 'kind' => 'payout', 'amount' => '300'])->assertOk();

        $replacement = $this->patchJson("/api/finance/savings-groups/entries/{$first}", [...$entry, 'amount' => '150'])->assertOk()->json('data.id');
        $this->assertNotNull(DB::table('finance_savings_entries')->find($first)->voided_at);

        $listed = $this->getJson('/api/finance/savings-groups')->assertOk();
        $this->assertSame('Family 2', $listed->json('data.groups.0.name'));
        $this->assertEquals(150.0, $listed->json('data.groups.0.paid'));
        $this->assertEquals(300.0, $listed->json('data.groups.0.received'));
        $this->assertEquals(1050.0, $listed->json('data.groups.0.remaining'));
        $this->assertEquals(-150.0, $listed->json('data.groups.0.position'));
        $this->assertCount(2, $listed->json('data.entries.data'));

        $this->patchJson("/api/finance/savings-groups/{$id}", [...$group, 'starts_on' => now()->addDay()->toDateString(), 'ends_on' => now()->addYear()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('starts_on');
        $this->deleteJson("/api/finance/savings-groups/entries/{$replacement}")->assertOk();
        $this->deleteJson("/api/finance/savings-groups/entries/{$replacement}")->assertNotFound();

        $this->signInAs('employee');
        $this->getJson('/api/finance/savings-groups')->assertForbidden();
    }
}
