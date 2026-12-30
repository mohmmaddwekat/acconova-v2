<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartyOffsetTest extends TestCase
{
    use RefreshDatabase;

    public function test_offset_settles_the_sale_and_part_of_the_purchase_then_void_restores_both(): void
    {
        $this->signIn();
        $partyId = $this->dualParty('Khattab');
        $productId = $this->product('Offset Product A');
        $purchaseId = $this->issuedInvoice('purchase_invoice', $partyId, $productId, '9000', '2026-01-05');
        $saleId = $this->issuedInvoice('sale_invoice', $partyId, $productId, '5000', '2026-01-10');

        $this->getJson('/api/parties/offsets')->assertOk()->assertJsonPath('data.0.available', 5000)->assertJsonPath('data.0.currency', 'ILS');
        $preview = $this->postJson("/api/parties/{$partyId}/offsets/preview")->assertOk()->json('data');
        $this->assertSame(5000.0, (float) $preview['total']);
        $this->assertCount(1, $preview['pairs']);

        $result = $this->postJson("/api/parties/{$partyId}/offsets", ['notes' => 'مقاصة'])
            ->assertCreated()->json('data');

        $this->assertSame(5000.0, (float) $result['total']);
        $this->assertDatabaseHas('financial_documents', ['id' => $saleId, 'status' => 'paid', 'balance_due' => '0.0000']);
        $this->assertDatabaseHas('financial_documents', ['id' => $purchaseId, 'status' => 'partially_paid', 'balance_due' => '4000.0000']);
        $this->assertDatabaseCount('cash_movements', 0);

        $query = '?date_from=2026-01-01&date_to='.now()->toDateString();
        $combined = $this->getJson("/api/parties/{$partyId}/account".$query.'&scope=all')->assertOk()->json();
        $offset = collect($combined['transactions'])->where('type', 'offset')->sole();
        $this->assertSame('5000.0000', $offset['amount']);
        $this->assertSame('0.0000', $offset['debit']);
        $this->assertSame('0.0000', $offset['credit']);
        $this->assertSame('-4000.0000', $offset['balance']);
        $this->assertSame('-4000.0000', $combined['summary']['closing_balance']);
        $this->assertCount(2, collect($combined['transactions'])->where('type', 'invoice'));
        $this->assertCount(1, $offset['offset_sale_numbers']);
        $this->assertCount(1, $offset['offset_purchase_numbers']);
        $this->assertSame('0.0000', $combined['positions']['customer']);
        $this->assertSame('4000.0000', $combined['positions']['supplier']);

        foreach (['customer', 'supplier'] as $scope) {
            $side = $this->getJson("/api/parties/{$partyId}/account".$query.'&scope='.$scope)->assertOk()->json();
            $line = collect($side['transactions'])->where('type', 'adjustment')->sole();
            $this->assertSame($result['group'], $line['offset_group']);
            $this->assertSame('5000.0000', $line['credit']);
        }

        $this->postJson("/api/parties/offsets/{$result['group']}/void", ['reason' => 'خطأ'])
            ->assertOk()->assertJsonPath('data.voided', 2);

        $this->assertDatabaseHas('financial_documents', ['id' => $saleId, 'status' => 'issued', 'balance_due' => '5000.0000']);
        $this->assertDatabaseHas('financial_documents', ['id' => $purchaseId, 'status' => 'issued', 'balance_due' => '9000.0000']);
        $afterVoid = $this->getJson("/api/parties/{$partyId}/account".$query.'&scope=all')->assertOk()->json();
        $this->assertCount(0, collect($afterVoid['transactions'])->where('type', 'offset'));
        $this->assertSame('-4000.0000', $afterVoid['summary']['closing_balance']);
    }

    public function test_partial_amount_is_capped_and_single_role_party_is_rejected(): void
    {
        $this->signIn();
        $partyId = $this->dualParty('Capped Party');
        $productId = $this->product('Offset Product B');
        $this->issuedInvoice('purchase_invoice', $partyId, $productId, '300', '2026-02-01');
        $saleId = $this->issuedInvoice('sale_invoice', $partyId, $productId, '1000', '2026-02-02');

        $this->postJson("/api/parties/{$partyId}/offsets", ['amount' => '400'])->assertUnprocessable();

        $this->postJson("/api/parties/{$partyId}/offsets", ['amount' => '100'])->assertCreated();
        $this->assertDatabaseHas('financial_documents', ['id' => $saleId, 'status' => 'partially_paid', 'balance_due' => '900.0000']);

        $customerOnly = (int) $this->postJson('/api/parties', [
            'type' => 'company', 'company_name' => 'Only Customer', 'roles' => ['customer'],
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/parties/{$customerOnly}/offsets")->assertUnprocessable();
    }

    public function test_history_keeps_both_sides_of_a_matched_group_and_counts_each_pair_once(): void
    {
        $this->signIn();
        $party = $this->dualParty('History buyer');
        $product = $this->product('History item');
        $this->issuedInvoice('purchase_invoice', $party, $product, '70', '2026-02-01');
        $this->issuedInvoice('purchase_invoice', $party, $product, '50', '2026-02-02');
        $this->issuedInvoice('sale_invoice', $party, $product, '100', '2026-02-03');
        $path = "/api/parties/{$party}/offsets";
        $this->postJson($path.'/preview', ['amount' => '101'])->assertUnprocessable();
        $preview = $this->postJson($path.'/preview')->assertOk()->json('data');
        $this->postJson($path, ['amount' => '60', 'preview_key' => $preview['preview_key']])
            ->assertUnprocessable()->assertJsonValidationErrors('preview_key');
        $group = $this->postJson($path, ['preview_key' => $preview['preview_key']])->assertCreated()->json('data.group');
        $history = '/api/parties/offsets/history';
        $this->getJson($history.'?q='.$preview['pairs'][0]['purchase_number'])->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.group', $group)
            ->assertJsonPath('data.0.amount', '100.0000')->assertJsonPath('data.0.status', 'posted')
            ->assertJsonCount(4, 'data.0.entries')->assertJsonFragment(['document' => $preview['pairs'][1]['purchase_number']]);
        $this->postJson("/api/parties/offsets/{$group}/void", ['reason' => 'Correction'])->assertOk();
        $this->getJson($history.'?status=posted')->assertOk()->assertJsonPath('total', 0);
        $this->getJson($history.'?q=History&status=voided')->assertOk()->assertJsonPath('data.0.status', 'voided');
        $this->getJson($history.'?status=unknown')->assertUnprocessable();
        $this->signIn();
        $this->getJson($history)->assertOk()->assertJsonPath('total', 0);
    }

    public function test_history_requires_management_of_both_invoice_types(): void
    {
        $user = User::factory()->create();
        $org = Organization::create(['name' => 'Read only']);
        $org->users()->attach($user->id, ['role' => 'employee']);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $org->id])
            ->getJson('/api/parties/offsets/history')->assertForbidden();
    }

    private function signIn(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Offset workspace']);
        $organization->forceFill(['preferences' => ['auto_party_offset' => false]])->save();
        $organization->users()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)->withSession([
            OrganizationAccess::SESSION_KEY => $organization->id,
        ]);
    }

    private function dualParty(string $name): int
    {
        return (int) $this->postJson('/api/parties', [
            'type' => 'company',
            'company_name' => $name,
            'roles' => ['customer', 'supplier'],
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

    private function issuedInvoice(string $kind, int $partyId, int $productId, string $price, string $date): int
    {
        $id = (int) $this->postJson('/api/finance/documents', [
            'kind' => $kind,
            'party_id' => $partyId,
            'issue_date' => $date,
            'currency' => 'ILS',
            'lines' => [[
                'product_id' => $productId,
                'description' => 'Offset line',
                'quantity' => '1',
                'unit' => 'unit',
                'unit_price' => $price,
                'discount_percent' => '0',
                'tax_rate' => '0',
                'affects_inventory' => false,
            ]],
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/finance/documents/{$id}/issue", ['acknowledge_warnings' => true])->assertOk();

        return $id;
    }
}
