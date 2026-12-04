<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Enums\ProductType;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DispatchCertificateTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $this->organization = Organization::create(['name' => 'Dispatch workspace']);
        $this->organization->users()->attach($user->id, ['role' => 'owner']);
        app(TenantContext::class)->set($this->organization, OrganizationRole::Owner);

        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);
    }

    public function test_a_certificate_copies_the_customer_and_lines_of_a_sales_invoice_without_prices(): void
    {
        $product = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'pc', 'unit_price' => 5, 'cost_price' => 2, 'tax_rate' => 0]);
        $partyId = DB::table('parties')->insertGetId(['organization_id' => $this->organization->id, 'type' => 'company', 'company_name' => 'Customer Ltd', 'created_at' => now(), 'updated_at' => now()]);
        $document = FinancialDocument::create([
            'party_id' => $partyId, 'kind' => 'sale_invoice', 'number' => 'S-1', 'status' => 'issued', 'issue_date' => '2026-05-10',
            'currency' => 'ILS', 'total' => '50', 'paid_total' => '0', 'balance_due' => '50', 'credit_total' => '0',
        ]);
        FinancialDocumentLine::create([
            'financial_document_id' => $document->id, 'product_id' => $product->id, 'description' => 'Bottle', 'unit_snapshot' => 'pc',
            'quantity' => '10', 'unit_price' => '5', 'line_subtotal' => '50', 'line_discount' => '0',
        ]);

        $data = $this->postJson('/api/finance/dispatch-certificates', ['financial_document_id' => $document->id])->assertCreated()->json('data');

        $this->assertSame('Customer Ltd', $data['customer_name']);
        $this->assertSame([['product_name' => 'Bottle', 'quantity' => 10, 'unit' => 'pc', 'sold' => null, 'returned' => null]], $data['lines']);
        $this->assertArrayNotHasKey('unit_price', $data['lines'][0]);
    }

    public function test_numbers_follow_one_another_and_a_certificate_can_be_written_from_scratch(): void
    {
        $payload = ['customer_name' => 'Walk-in', 'lines' => [['product_name' => 'Crate', 'quantity' => 3, 'unit' => 'box']]];

        $first = $this->postJson('/api/finance/dispatch-certificates', $payload)->assertCreated()->json('data.number');
        $second = $this->postJson('/api/finance/dispatch-certificates', $payload)->assertCreated()->json('data.number');

        $this->assertStringEndsWith('0001', $first);
        $this->assertStringEndsWith('0002', $second);
        $this->assertCount(2, $this->getJson('/api/finance/dispatch-certificates')->assertOk()->json('data'));
    }

    public function test_a_saved_certificate_can_be_edited_with_layout_fields_and_keeps_its_number(): void
    {
        $created = $this->postJson('/api/finance/dispatch-certificates', [
            'customer_name' => 'Walk-in',
            'owner_name' => 'Owner A',
            'operator_number' => 'OP-77',
            'issued_time' => '09:30',
            'lines' => [['product_name' => 'Crate', 'quantity' => 10, 'unit' => 'box']],
        ])->assertCreated()->json('data');

        $this->assertNull($created['vehicle_number']);
        $this->assertSame('09:30', $created['issued_time']);

        $edited = $this->patchJson("/api/finance/dispatch-certificates/{$created['id']}", [
            'customer_name' => 'Walk-in',
            'vehicle_number' => '12-345-67',
            'lines' => [['product_name' => 'Crate', 'quantity' => 10, 'unit' => 'box', 'sold' => 7, 'returned' => 3]],
        ])->assertOk()->json('data');

        $this->assertSame($created['number'], $edited['number']);
        $this->assertSame('12-345-67', $edited['vehicle_number']);
        $this->assertEquals(7, $edited['lines'][0]['sold']);
        $this->assertEquals(3, $edited['lines'][0]['returned']);
        $this->assertCount(1, $this->getJson('/api/finance/dispatch-certificates')->json('data'));

        $this->patchJson("/api/finance/dispatch-certificates/{$created['id']}", ['customer_name' => '', 'lines' => []])->assertUnprocessable();
        $this->patchJson("/api/finance/dispatch-certificates/{$created['id']}", [
            'customer_name' => 'X',
            'lines' => [['product_name' => 'Crate', 'quantity' => 1, 'sold' => -1]],
        ])->assertUnprocessable();
    }

    public function test_a_certificate_needs_a_customer_and_at_least_one_line(): void
    {
        $this->postJson('/api/finance/dispatch-certificates', ['customer_name' => 'Nobody'])->assertUnprocessable();
        $this->postJson('/api/finance/dispatch-certificates', ['lines' => [['product_name' => 'Crate', 'quantity' => 1]]])->assertUnprocessable();
    }
}
