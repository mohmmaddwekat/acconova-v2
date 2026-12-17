<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcurementReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_procurement_report_hides_unawarded_offer_prices_and_isolates_tenants(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Tender reporting workspace']);
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        $supplier = $this->postJson('/api/parties', [
            'type' => 'company', 'company_name' => 'Report supplier', 'roles' => ['supplier'],
        ])->assertCreated()->json('data.id');
        $date = today()->toDateString();
        $id = $this->postJson('/api/procurement/tenders', [
            'type' => 'rfp', 'title' => 'Test equipment', 'requirements' => 'Test requirements',
            'budget' => '300', 'deadline' => $date, 'sealed' => true,
            'items' => [['description' => 'Equipment', 'quantity' => '2']],
            'weights' => ['price' => 40, 'technical' => 30, 'delivery' => 20, 'warranty' => 10],
        ])->assertCreated()->json('data.id');
        $base = '/api/procurement/tenders/'.$id;
        $link = $this->postJson($base.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url');
        $this->postJson($base.'/publish')->assertOk();
        $this->postJson(parse_url($link, PHP_URL_PATH), [
            'unit_prices' => ['100'], 'technical' => 'Complete', 'delivery_days' => 5,
            'warranty_months' => 12, 'payment_terms' => 'Net 30',
        ])->assertCreated();

        $path = '/api/reports/procurement?from='.$date.'&to='.$date;
        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.totals.tenders', 1)->assertJsonPath('data.totals.invited', 1)
            ->assertJsonPath('data.totals.submitted', 1)->assertJsonPath('data.rows.0.awarded_value', null)
            ->assertJsonCount(0, 'data.currencies')->assertJsonPath('data.suppliers.0.wins', 0);
        $this->getJson('/api/reports/procurement?from=invalid&to='.$date)->assertUnprocessable();

        $invitation = $this->getJson('/api/procurement/tenders')->assertOk()->json('data.0.offers.0.id');
        $this->travel(2)->days();
        $this->postJson($base.'/close')->assertOk();
        $this->patchJson($base.'/offers/'.$invitation.'/score', [
            'technical' => 80, 'delivery' => 90, 'warranty' => 80,
        ])->assertOk();
        $this->postJson($base.'/award', ['invitation_id' => $invitation, 'reason' => 'Best evaluated offer'])->assertOk();

        $report = $this->getJson($path)->assertOk()
            ->assertJsonPath('data.totals.by_status.awarded', 1)
            ->assertJsonPath('data.suppliers.0.wins', 1)
            ->assertJsonPath('data.currencies.0.budget_count', 1);
        $this->assertEquals(200, $report->json('data.rows.0.awarded_value'));
        $this->assertEquals(100, $report->json('data.currencies.0.budget_difference'));

        $other = User::factory()->create();
        $otherOrganization = Organization::create(['name' => 'Other reporting workspace']);
        $otherOrganization->users()->attach($other->id, ['role' => 'owner']);
        $this->actingAs($other)->withSession([OrganizationAccess::SESSION_KEY => $otherOrganization->id]);
        $this->getJson($path)->assertOk()->assertJsonPath('data.totals.tenders', 0)
            ->assertJsonCount(0, 'data.suppliers')->assertJsonCount(0, 'data.rows');

        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson($path)->assertForbidden();
    }
}
