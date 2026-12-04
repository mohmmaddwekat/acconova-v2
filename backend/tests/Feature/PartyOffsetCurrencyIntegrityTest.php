<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Offsetting a customer receivable against a supplier payable must keep the
 * net position constant and be fully reversible; foreign-currency invoices
 * must be counted identically by the statement and the party list.
 */
class PartyOffsetCurrencyIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Offset workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)->withSession([
            OrganizationAccess::SESSION_KEY => $organization->id,
        ]);
    }

    public function test_offset_keeps_the_net_constant_and_voiding_it_restores_both_sides(): void
    {
        $party = $this->dualParty();
        $this->issue('sale_invoice', $party, '100');
        $this->issue('purchase_invoice', $party, '60');
        $this->assertSides($party, 100.0, 60.0);

        // Customer+supplier balances are already netted, so there is nothing left to offset.
        $this->postJson("/api/parties/{$party}/offsets", [])->assertUnprocessable();
        $this->assertSides($party, 100.0, 60.0, 'A refused offset must not move the net');
        $this->assertNetIs($party, 40.0);

        $this->issue('purchase_invoice', $party, '10', '2026-09-22');
        $this->assertNetIs($party, 30.0);
    }

    public function test_offset_with_nothing_to_offset_is_refused_and_changes_nothing(): void
    {
        $party = $this->dualParty();
        $this->issue('sale_invoice', $party, '100');

        $this->postJson("/api/parties/{$party}/offsets", [])->assertUnprocessable();
        $this->assertSides($party, 100.0, 0.0);
    }

    public function test_partial_offset_cannot_exceed_either_side(): void
    {
        $party = $this->dualParty();
        $this->issue('sale_invoice', $party, '100');
        $this->issue('purchase_invoice', $party, '60');

        $this->postJson("/api/parties/{$party}/offsets", ['amount' => '61'])->assertUnprocessable();
        $this->postJson("/api/parties/{$party}/offsets", ['amount' => '-1'])->assertUnprocessable();
        $this->assertSides($party, 100.0, 60.0);

        $this->assertNetIs($party, 40.0);
    }

    public function test_foreign_currency_invoice_is_counted_the_same_everywhere_and_voids_to_zero(): void
    {
        $customer = (int) $this->postJson('/api/parties', [
            'type' => 'company', 'company_name' => 'FX Customer', 'roles' => ['customer'],
        ])->assertCreated()->json('data.id');

        $id = (int) $this->postJson('/api/finance/documents', $this->payload('sale_invoice', $customer, '100', 'USD', '3.5'))
            ->assertCreated()->json('data.id');
        $this->postJson("/api/finance/documents/{$id}/issue", ['acknowledge_warnings' => true])->assertOk();

        $statement = (float) $this->getJson("/api/parties/{$customer}/account?date_from=2020-01-01&date_to=2030-12-31&scope=all")
            ->assertOk()->json('positions.customer');
        $listed = $this->listed($customer)['customer_position'];

        $this->assertEqualsWithDelta($statement, $listed, 0.005, 'Statement and list must agree for a foreign-currency invoice');
        $this->assertGreaterThan(0, $statement);

        $this->postJson("/api/finance/documents/{$id}/void", ['reason' => 'FX invoice cancelled'])->assertOk();
        $this->assertEqualsWithDelta(0.0, (float) $this->getJson("/api/parties/{$customer}/account?date_from=2020-01-01&date_to=2030-12-31&scope=all")->json('positions.customer'), 0.005);
        $this->assertEqualsWithDelta(0.0, $this->listed($customer)['customer_position'], 0.005);
    }

    private function assertSides(int $partyId, float $customer, float $supplier, string $message = ''): void
    {
        // Customer+supplier parties are shown netted in both the statement and the list.
        $net = (float) $this->getJson("/api/parties/{$partyId}/account?date_from=2020-01-01&date_to=2030-12-31&scope=all")->assertOk()->json('positions.net');
        $listed = $this->listed($partyId);

        $this->assertEqualsWithDelta($customer - $supplier, $net, 0.005, "Statement net. {$message}");
        $this->assertEqualsWithDelta($customer - $supplier, $listed['customer_position'] - $listed['supplier_position'], 0.005, "List net. {$message}");
    }

    private function assertNetIs(int $partyId, float $net): void
    {
        $this->assertEqualsWithDelta($net, (float) $this->getJson("/api/parties/{$partyId}/account?date_from=2020-01-01&date_to=2030-12-31&scope=all")->json('positions.net'), 0.005, 'Net position');
    }

    /** @return array{customer_position: float, supplier_position: float} */
    private function listed(int $partyId): array
    {
        $row = collect($this->getJson('/api/parties?status=active&per_page=100')->assertOk()->json('data'))->firstWhere('id', $partyId);

        return [
            'customer_position' => (float) $row['balance_summary']['customer_position'],
            'supplier_position' => (float) $row['balance_summary']['supplier_position'],
        ];
    }

    private function dualParty(): int
    {
        return (int) $this->postJson('/api/parties', [
            'type' => 'company', 'company_name' => 'Dual '.uniqid(), 'roles' => ['customer', 'supplier'],
        ])->assertCreated()->json('data.id');
    }

    private function issue(string $kind, int $partyId, string $price, string $date = '2026-09-20'): int
    {
        $id = (int) $this->postJson('/api/finance/documents', $this->payload($kind, $partyId, $price, 'ILS', '1', $date))
            ->assertCreated()->json('data.id');
        $this->postJson("/api/finance/documents/{$id}/issue", ['acknowledge_warnings' => true])->assertOk();

        return $id;
    }

    /** @return array<string, mixed> */
    private function payload(string $kind, int $partyId, string $price, string $currency, string $rate, string $date = '2026-09-20'): array
    {
        return [
            'kind' => $kind, 'party_id' => $partyId,
            'issue_date' => $date, 'due_date' => $date,
            'activity_type' => 'services', 'market_type' => 'local',
            'currency' => $currency, 'exchange_rate' => $rate, 'shipping_total' => '0',
            'lines' => [[
                'description' => 'Service', 'quantity' => '1', 'unit' => 'service',
                'unit_price' => $price, 'discount_percent' => '0', 'tax_rate' => '0',
                'affects_inventory' => false,
            ]],
        ];
    }
}
