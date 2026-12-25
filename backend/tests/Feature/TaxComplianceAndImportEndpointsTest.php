<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/**
 * Pins tax rules and government obligations, and the finance import
 * template, preview and commit endpoints.
 */
class TaxComplianceAndImportEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->organization = Organization::create(['name' => 'Tax Co']);
        $this->signInAs('owner');
    }

    private function signInAs(string $role): User
    {
        $user = User::factory()->create();
        $this->organization->users()->attach($user->id, ['role' => $role]);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(array $overrides = []): array
    {
        return [...[
            'name' => 'VAT 16', 'code' => 'VAT-16', 'tax_type' => 'vat', 'country_code' => 'PS', 'applies_to' => 'both',
            'rate' => '16', 'inclusive' => false, 'recoverable' => true, 'active' => true,
        ], ...$overrides];
    }

    public function test_tax_rules_and_obligations_can_be_created_and_listed(): void
    {
        $id = (int) $this->postJson('/api/finance/tax-rules', $this->rule())->assertCreated()->assertJsonPath('data.code', 'VAT-16')->json('data.id');
        $this->patchJson("/api/finance/tax-rules/{$id}", $this->rule(['name' => 'VAT sixteen']))->assertOk()->assertJsonPath('data.name', 'VAT sixteen');
        $this->patchJson("/api/finance/tax-rules/{$id}", $this->rule(['code' => 'VAT-16']))->assertOk();

        $this->postJson('/api/finance/tax-rules', $this->rule())->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->patchJson('/api/finance/tax-rules/999999', $this->rule())->assertNotFound();

        $obligation = [
            'tax_rule_id' => $id, 'authority_name' => 'Tax Dept', 'title' => 'Q1 VAT', 'obligation_type' => 'vat', 'country_code' => 'PS',
            'due_date' => '2026-10-15', 'amount' => '250.50', 'currency' => 'USD',
        ];
        $this->postJson('/api/finance/government-obligations', [...$obligation, 'tax_rule_id' => 999999])->assertNotFound();
        $this->postJson('/api/finance/government-obligations', $obligation)->assertCreated()
            ->assertJsonPath('data.status', 'open')->assertJsonPath('data.balance_due', '250.5000')->assertJsonPath('data.currency', 'ILS');

        $this->getJson('/api/finance/taxes')->assertOk()
            ->assertJsonPath('currency', 'ILS')->assertJsonCount(1, 'rules')->assertJsonCount(1, 'obligations')
            ->assertJsonPath('rules.0.code', 'VAT-16')->assertJsonPath('obligations.0.title', 'Q1 VAT');
    }

    public function test_tax_endpoints_require_permission(): void
    {
        $this->signInAs('employee');

        $this->postJson('/api/finance/tax-rules', $this->rule())->assertForbidden();
        $this->postJson('/api/finance/government-obligations', [])->assertForbidden();
    }

    public function test_import_template_and_preview_work_and_check_permission(): void
    {
        $this->get('/api/finance-import/template/cash_movements')->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get('/api/finance-import/template/unknown')->assertNotFound();

        $file = UploadedFile::fake()->createWithContent('rows.csv', "direction,amount\nincoming,10\n");
        $this->post('/api/finance-import/preview', ['type' => 'cash_movements', 'file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('row_count', 1)->assertJsonPath('ready', false)->assertJsonStructure(['missing_required']);

        $empty = UploadedFile::fake()->createWithContent('rows.csv', "direction,amount\n");
        $this->post('/api/finance-import/commit', ['type' => 'cash_movements', 'file' => $empty], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->signInAs('employee');
        $this->get('/api/finance-import/template/sales_invoices')->assertForbidden();
    }
}
