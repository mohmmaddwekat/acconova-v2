<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProcurementContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_contract_lifecycle_expiry_and_pending_obligations_are_tenant_scoped(): void
    {
        [$owner, $organization, $supplier] = $this->workspace('Primary');
        $payload = [
            'supplier_id' => $supplier, 'title' => 'Materials agreement', 'value' => '250',
            'starts_on' => today()->subDays(10)->toDateString(), 'ends_on' => today()->addDays(5)->toDateString(),
            'notice_days' => 10,
        ];
        $id = (int) $this->postJson('/api/procurement/contracts', $payload)->assertCreated()->json('data.id');
        $path = '/api/procurement/contracts/'.$id;
        $this->patchJson($path, $payload + ['reference' => 'AG-1'])->assertOk();
        $task = $this->postJson($path.'/obligations', [
            'title' => 'Inspect materials', 'due_on' => today()->subDay()->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->postJson($path.'/transition', ['status' => 'active', 'reason' => 'Internal confirmation'])->assertOk();
        $this->getJson('/api/procurement/contracts')->assertOk()
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.expiring', true)
            ->assertJsonPath('data.0.late_obligations', 1);
        $this->patchJson($path, $payload)->assertUnprocessable();
        $this->postJson($path.'/transition', ['status' => 'completed', 'reason' => 'Close'])->assertUnprocessable();
        $this->patchJson($path.'/obligations/'.$task, ['status' => 'completed', 'resolution' => 'Checked'])->assertOk();
        $this->postJson($path.'/transition', ['status' => 'completed', 'reason' => 'All obligations resolved'])->assertOk();
        $this->assertDatabaseHas('procurement_contracts', ['id' => $id, 'organization_id' => $organization->id, 'status' => 'completed']);
        $this->assertDatabaseHas('procurement_contract_obligations', ['id' => $task, 'status' => 'completed', 'resolved_by' => $owner->id]);
        $this->assertDatabaseCount('financial_documents', 0);

        [$other, $foreign] = $this->workspace('Foreign');
        $this->getJson('/api/procurement/contracts')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson($path.'/transition', ['status' => 'cancelled', 'reason' => 'Foreign attempt'])->assertNotFound();

        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson('/api/procurement/contracts')->assertForbidden();
    }

    public function test_linked_contract_uses_awarded_supplier_currency_and_price_not_client_values(): void
    {
        [$owner, $organization, $supplier] = $this->workspace('Tender');
        $tender = DB::table('procurement_tenders')->insertGetId([
            'organization_id' => $organization->id, 'number' => 'RFQ-1', 'type' => 'rfq',
            'title' => 'Purchase materials', 'requirements' => 'Requirements', 'currency' => 'USD',
            'status' => 'awarded', 'deadline' => today()->subDay()->toDateString(), 'sealed' => true,
            'items' => json_encode([['description' => 'Item', 'quantity' => 2]]), 'weights' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $invitation = DB::table('procurement_tender_invitations')->insertGetId([
            'organization_id' => $organization->id, 'tender_id' => $tender, 'supplier_id' => $supplier,
            'token_hash' => hash('sha256', 'test-invite'), 'total' => '125', 'submitted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('procurement_tenders')->where('id', $tender)->update(['winning_invitation_id' => $invitation]);
        $payload = [
            'tender_id' => $tender, 'supplier_id' => 999999, 'value' => '1', 'title' => 'Tender contract',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addDays(60)->toDateString(), 'notice_days' => 30,
        ];
        $id = $this->postJson('/api/procurement/contracts', $payload)->assertCreated()->json('data.id');
        $this->assertDatabaseHas('procurement_contracts', ['id' => $id, 'supplier_id' => $supplier, 'currency' => 'USD', 'value' => 125]);
        $this->postJson('/api/procurement/contracts', $payload)->assertUnprocessable();
        DB::table('procurement_tenders')->where('id', $tender)->update(['status' => 'open']);
        $this->postJson('/api/procurement/contracts', $payload)->assertNotFound();
    }

    private function workspace(string $name): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => $name]);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $supplier = (int) $this->postJson('/api/parties', [
            'type' => 'company', 'company_name' => $name.' supplier', 'roles' => ['supplier'],
        ])->assertCreated()->json('data.id');

        return [$user, $organization, $supplier];
    }
}
