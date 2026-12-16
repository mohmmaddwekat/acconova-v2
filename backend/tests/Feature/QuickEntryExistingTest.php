<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QuickEntryExistingTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_entries_for_a_party_and_date_are_reported_before_they_are_typed_again(): void
    {
        $this->signIn();
        $customerId = $this->party('customer', 'Repeat Customer');
        $otherId = $this->party('customer', 'Other Customer');
        $productId = $this->product('Repeat Product');

        $this->postJson('/api/quick-entry', [
            'rows' => [
                ['type' => 'sale', 'date' => '2026-03-02', 'party_id' => $customerId, 'lines' => [['product_id' => $productId, 'quantity' => '4', 'unit_price' => '25']]],
                ['type' => 'receipt', 'date' => '2026-03-02', 'party_id' => $customerId, 'payment' => ['amount' => '60', 'method' => 'cash']],
                ['type' => 'misc', 'date' => '2026-03-02', 'lines' => [['product_id' => $productId, 'quantity' => '1', 'unit_price' => '30']]],
            ],
        ])->assertOk();

        $sale = $this->getJson("/api/quick-entry/existing?type=sale&date=2026-03-02&party_id={$customerId}")->assertOk()->json('data');

        $this->assertCount(1, $sale);
        $this->assertSame('100.0000', $sale[0]['amount']);
        $this->assertSame('4.0000', $sale[0]['lines'][0]['quantity']);

        $receipt = $this->getJson("/api/quick-entry/existing?type=receipt&date=2026-03-02&party_id={$customerId}")->assertOk()->json('data');

        $this->assertCount(1, $receipt);
        $this->assertSame('60.0000', $receipt[0]['amount']);
        $this->assertSame('cash', $receipt[0]['method']);

        $misc = $this->getJson('/api/quick-entry/existing?type=misc&date=2026-03-02')->assertOk()->json('data');

        $this->assertCount(1, $misc);
        $this->assertSame('30.0000', $misc[0]['amount']);

        $this->getJson("/api/quick-entry/existing?type=sale&date=2026-03-03&party_id={$customerId}")->assertOk()->assertJson(['data' => []]);
        $this->getJson("/api/quick-entry/existing?type=sale&date=2026-03-02&party_id={$otherId}")->assertOk()->assertJson(['data' => []]);
        $this->getJson('/api/quick-entry/existing?type=sale&date=2026-03-02')->assertUnprocessable();
    }

    public function test_history_lists_saved_rows_by_day_with_zero_counts_and_source_ids(): void
    {
        $this->signIn();
        $customer = $this->party('customer', 'History Customer');
        $product = $this->product('History Product');
        $this->postJson('/api/quick-entry', ['rows' => [
            ['type' => 'sale', 'date' => '2026-03-02', 'party_id' => $customer, 'lines' => [['product_id' => $product, 'quantity' => '4', 'unit_price' => '25']]],
            ['type' => 'receipt', 'date' => '2026-03-02', 'party_id' => $customer, 'payment' => ['amount' => '60', 'method' => 'cash']],
            ['type' => 'receipt', 'date' => '2026-03-03', 'party_id' => $customer, 'payment' => ['amount' => '10', 'method' => 'cash']],
        ]])->assertOk()->assertJsonPath('data.0.ok', true)->assertJsonPath('data.1.ok', true)->assertJsonPath('data.2.ok', true);

        $groups = collect($this->getJson('/api/quick-entry/history?date=2026-03-02')->assertOk()->json('data'))->keyBy('type');
        $this->assertSame(1, $groups['sale']['count']);
        $this->assertSame('100.0000', $groups['sale']['rows'][0]['amount']);
        $this->assertSame('document', $groups['sale']['rows'][0]['editor']);
        $this->assertSame(1, $groups['receipt']['count']);
        $this->assertSame('60.0000', $groups['receipt']['rows'][0]['amount']);
        $this->assertSame('History Customer', $groups['receipt']['rows'][0]['name']);
        $this->assertSame('cash', $groups['receipt']['rows'][0]['editor']);
        $this->assertSame(0, $groups['purchase']['count']);
        $this->assertSame([], $groups['purchase']['rows']);

        $filtered = collect($this->getJson('/api/quick-entry/history?date=2026-03-02&type=receipt')->assertOk()->json('data'))->keyBy('type');
        $this->assertSame(1, $filtered['sale']['count']);
        $this->assertSame([], $filtered['sale']['rows']);
        $this->assertSame($groups['receipt']['rows'][0]['id'], $filtered['receipt']['rows'][0]['id']);

        $otherDay = collect($this->getJson('/api/quick-entry/history?date=2026-03-03')->assertOk()->json('data'))->keyBy('type');
        $this->assertSame(0, $otherDay['sale']['count']);
        $this->assertSame('10.0000', $otherDay['receipt']['rows'][0]['amount']);
        $this->getJson('/api/quick-entry/history?date=not-a-date')->assertUnprocessable();

        $range = collect($this->getJson('/api/quick-entry/history?date=2026-03-02&end_date=2026-03-03')->assertOk()->json('data'))->keyBy('type');
        $this->assertSame(1, $range['sale']['count']);
        $this->assertSame(2, $range['receipt']['count']);
        $this->assertSame('2026-03-02', $range['sale']['rows'][0]['date']);
        $this->assertSame(['2026-03-02', '2026-03-03'], collect($range['receipt']['rows'])->pluck('date')->sort()->values()->all());
        $this->getJson('/api/quick-entry/history?date=2026-03-03&end_date=2026-03-02')->assertUnprocessable();

        $unified = $this->getJson('/api/quick-entry/history?date=2026-03-02&end_date=2026-03-03&unified=1')->assertOk()->assertJsonPath('pagination.total', 3)->assertJsonPath('pagination.last_page', 1);
        $this->assertCount(3, collect($unified->json('data'))->flatMap(fn ($group) => $group['rows']));
        $selected = $this->getJson('/api/quick-entry/history?date=2026-03-02&end_date=2026-03-04&days%5B%5D=2026-03-02&days%5B%5D=2026-03-04&unified=1')->assertOk()->assertJsonPath('pagination.total', 2);
        $this->assertSame(['2026-03-02'], collect($selected->json('data'))->flatMap(fn ($group) => $group['rows'])->pluck('date')->unique()->values()->all());

        // Another workspace must not see this workspace's history.
        $this->signIn();
        $other = collect($this->getJson('/api/quick-entry/history?date=2026-03-02')->assertOk()->json('data'))->keyBy('type');
        $this->assertSame(0, $other['sale']['count']);
        $this->assertSame(0, $other['receipt']['count']);
        $this->getJson('/api/quick-entry/history?date=2026-03-02&end_date=2026-03-03&unified=1')->assertOk()->assertJsonPath('pagination.total', 0);
    }

    public function test_unified_history_pages_globally_in_date_order(): void
    {
        $this->signIn();
        $customer = $this->party('customer', 'Pagination Customer');
        $product = $this->product('Pagination Product');
        $rows = [];
        for ($index = 0; $index < 51; $index++) {
            $date = Carbon::parse('2026-03-01')->addDays($index)->toDateString();
            $rows[] = $index % 2 === 0
                ? ['type' => 'receipt', 'date' => $date, 'party_id' => $customer, 'payment' => ['amount' => '1', 'method' => 'cash']]
                : ['type' => 'sale', 'date' => $date, 'party_id' => $customer, 'lines' => [['product_id' => $product, 'quantity' => '1', 'unit_price' => '1']]];
        }
        foreach (array_chunk(array_reverse($rows), 10) as $batch) {
            $result = $this->postJson('/api/quick-entry', ['rows' => $batch])->assertOk();
            foreach ($result->json('data') as $entry) {
                $this->assertTrue($entry['ok']);
            }
        }

        $url = '/api/quick-entry/history?date=2026-03-01&end_date=2026-04-30&unified=1';
        $first = $this->getJson($url)->assertOk()->assertJsonPath('pagination.total', 51)->assertJsonPath('pagination.last_page', 2);
        $second = $this->getJson($url.'&page=2')->assertOk()->assertJsonPath('pagination.page', 2);
        $firstDates = collect($first->json('data'))->flatMap(fn ($group) => $group['rows'])->pluck('date');
        $secondDates = collect($second->json('data'))->flatMap(fn ($group) => $group['rows'])->pluck('date');
        $this->assertCount(50, $firstDates);
        $this->assertSame('2026-04-19', $firstDates->max());
        $this->assertSame(['2026-04-20'], $secondDates->all());

        // Calendar changes must retrieve exactly the selected days, even if a previous single-day bound is sent.
        $calendarUrl = '/api/quick-entry/history?date=2026-03-16&end_date=2026-03-16&unified=1';
        $threeDays = $this->getJson($calendarUrl.'&days%5B%5D=2026-03-14&days%5B%5D=2026-03-15&days%5B%5D=2026-03-16')
            ->assertOk()->assertJsonPath('pagination.total', 3);
        $this->assertSame(['2026-03-14', '2026-03-15', '2026-03-16'], collect($threeDays->json('data'))->flatMap(fn ($group) => $group['rows'])->pluck('date')->sort()->values()->all());

        $twoDays = $this->getJson($calendarUrl.'&days%5B%5D=2026-03-14&days%5B%5D=2026-03-16')
            ->assertOk()->assertJsonPath('pagination.total', 2);
        $this->assertSame(['2026-03-14', '2026-03-16'], collect($twoDays->json('data'))->flatMap(fn ($group) => $group['rows'])->pluck('date')->sort()->values()->all());
        $this->getJson($calendarUrl)->assertOk()->assertJsonPath('pagination.total', 1);
    }

    private function signIn(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Quick entry workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);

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
}
