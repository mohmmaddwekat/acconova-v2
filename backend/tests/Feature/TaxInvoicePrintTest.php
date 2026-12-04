<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaxInvoicePrintTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $this->organization = Organization::create(['name' => 'Tax print workspace']);
        $this->organization->users()->attach($user->id, ['role' => 'owner']);
        app(TenantContext::class)->set($this->organization, OrganizationRole::Owner);

        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);
    }

    public function test_it_copies_customer_lines_and_prices_from_a_sales_invoice_and_totals_them(): void
    {
        $partyId = DB::table('parties')->insertGetId(['organization_id' => $this->organization->id, 'type' => 'company', 'company_name' => 'Customer Ltd', 'created_at' => now(), 'updated_at' => now()]);
        $document = FinancialDocument::create([
            'party_id' => $partyId, 'kind' => 'sale_invoice', 'number' => 'S-1', 'status' => 'issued', 'issue_date' => '2026-05-10',
            'currency' => 'ILS', 'total' => '50', 'paid_total' => '0', 'balance_due' => '50', 'credit_total' => '0',
        ]);
        FinancialDocumentLine::create([
            'financial_document_id' => $document->id, 'description' => 'Bottle', 'unit_snapshot' => 'pc',
            'quantity' => '10', 'unit_price' => '2.5', 'line_subtotal' => '25', 'line_discount' => '0',
        ]);

        $data = $this->postJson('/api/finance/tax-invoice-prints', ['financial_document_id' => $document->id])->assertCreated()->json('data');

        $this->assertSame('Customer Ltd', $data['customer_name']);
        $this->assertEquals(2.5, $data['lines'][0]['unit_price']);
        $this->assertEqualsWithDelta(25.0, (float) $data['total'], 0.0001);
    }

    public function test_numbers_follow_one_another_and_an_edit_keeps_the_number_and_recomputes_the_total(): void
    {
        $payload = ['customer_name' => 'Walk-in', 'owner_name' => 'Owner A', 'operator_number' => '123', 'lines' => [['product_name' => 'Crate', 'quantity' => 3, 'unit' => 'box', 'unit_price' => 10.5]]];

        $first = $this->postJson('/api/finance/tax-invoice-prints', $payload)->assertCreated()->json('data');
        $second = $this->postJson('/api/finance/tax-invoice-prints', $payload)->assertCreated()->json('data');

        $this->assertStringEndsWith('0001', $first['number']);
        $this->assertStringEndsWith('0002', $second['number']);
        $this->assertEqualsWithDelta(31.5, (float) $first['total'], 0.0001);

        $edited = $this->patchJson("/api/finance/tax-invoice-prints/{$first['id']}", [
            'customer_name' => 'Walk-in 2',
            'lines' => [['product_name' => 'Crate', 'quantity' => 4, 'unit' => 'box', 'unit_price' => 10]],
        ])->assertOk()->json('data');

        $this->assertSame($first['number'], $edited['number']);
        $this->assertSame('Walk-in 2', $edited['customer_name']);
        $this->assertEqualsWithDelta(40.0, (float) $edited['total'], 0.0001);
        $this->assertCount(2, $this->getJson('/api/finance/tax-invoice-prints')->assertOk()->json('data'));
    }

    public function test_the_licensed_operator_number_comes_from_the_settings_for_new_and_edited_documents(): void
    {
        $this->organization->preferences = ['licensed_operator_number' => 'LIC-99'];
        $this->organization->save();
        app(TenantContext::class)->set($this->organization->refresh(), OrganizationRole::Owner);

        $created = $this->postJson('/api/finance/tax-invoice-prints', [
            'customer_name' => 'X',
            'operator_number' => 'TYPED-1',
            'lines' => [['product_name' => 'Crate', 'quantity' => 1, 'unit_price' => 5]],
        ])->assertCreated()->json('data');

        $this->assertSame('LIC-99', $created['operator_number']);
        $this->assertSame('LIC-99', $this->getJson('/api/finance/tax-invoice-prints')->json('meta.operator_number'));
        $this->assertSame('LIC-99', $this->getJson('/api/finance/dispatch-certificates')->json('meta.operator_number'));

        $dispatch = $this->postJson('/api/finance/dispatch-certificates', ['customer_name' => 'X', 'lines' => [['product_name' => 'Crate', 'quantity' => 1]]])->assertCreated()->json('data');
        $this->assertSame('LIC-99', $dispatch['operator_number']);
    }

    public function test_it_needs_a_customer_lines_and_valid_prices_and_never_touches_the_books(): void
    {
        $this->postJson('/api/finance/tax-invoice-prints', ['customer_name' => 'Nobody'])->assertUnprocessable();
        $this->postJson('/api/finance/tax-invoice-prints', ['lines' => [['product_name' => 'Crate', 'quantity' => 1, 'unit_price' => 1]]])->assertUnprocessable();
        $this->postJson('/api/finance/tax-invoice-prints', ['customer_name' => 'X', 'lines' => [['product_name' => 'Crate', 'quantity' => 1, 'unit_price' => -1]]])->assertUnprocessable();

        $this->assertSame(0, DB::table('financial_documents')->count());
        $this->assertSame(0, DB::table('tax_invoice_prints')->count());
    }
}
