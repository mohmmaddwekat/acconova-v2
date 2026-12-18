<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    public function test_independent_activation_policy_history_and_stale_requests(): void
    {
        [$owner, $organization, $supplier] = $this->workspace('Policy');
        $reviewer = User::factory()->create();
        $organization->users()->attach($reviewer->id, ['role' => 'admin']);
        $api = '/api/procurement/contracts';
        $this->patchJson($api.'/policy', ['activation_required' => true, 'reason' => 'Independent review'])->assertOk();
        $payload = [
            'supplier_id' => $supplier, 'title' => 'Test agreement', 'value' => '250',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addDays(60)->toDateString(),
            'notice_days' => 10,
        ];
        $id = (int) $this->postJson($api, $payload)->assertCreated()->json('data.id');
        $path = $api.'/'.$id;
        $transition = ['status' => 'active', 'reason' => 'Ready'];
        $this->postJson($path.'/transition', $transition)->assertAccepted()->assertJsonPath('approval_pending', true);
        $first = $this->getJson($api)->assertOk()->assertJsonPath('data.0.status', 'draft')->json('data.0.pending_approval.id');
        $decision = ['decision' => 'approved', 'reason' => 'Reviewed terms'];
        $this->postJson($path.'/approvals/'.$first.'/review', $decision)->assertForbidden();
        $this->postJson($path.'/transition', $transition)->assertUnprocessable();

        $this->patchJson($path, array_replace($payload, ['value' => '300']))->assertOk();
        $this->assertDatabaseHas('procurement_contract_approvals', ['id' => $first, 'status' => 'superseded']);
        $this->actingAs($reviewer)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson($path.'/approvals/'.$first.'/review', $decision)->assertUnprocessable();

        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson($path.'/transition', $transition)->assertAccepted();
        $second = $this->getJson($api)->assertOk()->json('data.0.pending_approval.id');
        $this->postJson($path.'/obligations', ['title' => 'Inspect delivery', 'due_on' => today()->toDateString()])->assertCreated();
        $this->assertDatabaseHas('procurement_contract_approvals', ['id' => $second, 'status' => 'superseded']);
        $this->postJson($path.'/transition', $transition)->assertAccepted();
        $third = $this->getJson($api)->assertOk()->json('data.0.pending_approval.id');

        [$foreignUser, $foreign] = $this->workspace('Foreign policy');
        $this->getJson($api)->assertOk()->assertJsonPath('activation_required', false);
        $this->postJson($path.'/approvals/'.$third.'/review', $decision)->assertNotFound();
        $this->getJson($path.'/history')->assertNotFound();

        $this->actingAs($reviewer)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson($path.'/approvals/'.$third.'/review', ['decision' => 'rejected', 'reason' => 'Needs revision'])->assertOk();
        $this->assertDatabaseHas('procurement_contracts', ['id' => $id, 'status' => 'draft']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson($path.'/transition', $transition)->assertAccepted();
        $fourth = $this->getJson($api)->assertOk()->json('data.0.pending_approval.id');
        $this->patchJson($api.'/policy', ['activation_required' => false, 'reason' => 'Policy changed'])->assertOk();
        $this->assertDatabaseHas('procurement_contract_approvals', ['id' => $fourth, 'status' => 'superseded']);
        $this->patchJson($api.'/policy', ['activation_required' => true, 'reason' => 'Review restored'])->assertOk();
        $this->postJson($path.'/transition', $transition)->assertAccepted();
        $fifth = $this->getJson($api)->assertOk()->json('data.0.pending_approval.id');
        $this->actingAs($reviewer)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson($path.'/approvals/'.$fifth.'/review', $decision)->assertOk();
        $this->postJson($path.'/approvals/'.$fifth.'/review', $decision)->assertUnprocessable();
        $this->assertDatabaseHas('procurement_contracts', ['id' => $id, 'status' => 'active', 'status_changed_by' => $reviewer->id]);
        $this->assertDatabaseHas('procurement_contract_approvals', ['id' => $fifth, 'status' => 'approved', 'reviewed_by' => $reviewer->id]);
        $this->getJson($path.'/history')->assertOk()->assertJsonPath('data.0.event', 'status_changed')
            ->assertJsonFragment(['event' => 'draft_updated'])->assertJsonFragment(['event' => 'activation_rejected']);
        $this->getJson($api.'/policy/history')->assertOk()->assertJsonCount(3, 'data');
        $this->assertDatabaseCount('financial_documents', 0);

        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson($path.'/history')->assertForbidden();
        $this->patchJson($api.'/policy', ['activation_required' => false, 'reason' => 'Unauthorized'])->assertForbidden();
        $this->postJson($path.'/approvals/'.$fifth.'/review', $decision)->assertForbidden();
    }

    public function test_private_contract_attachments_are_versioned_tenant_scoped_and_invalidate_approval(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        [$owner, $organization, $supplier] = $this->workspace('Attachments');
        $api = '/api/procurement/contracts';
        $this->patchJson($api.'/policy', ['activation_required' => true, 'reason' => 'Review required'])->assertOk();
        $payload = [
            'supplier_id' => $supplier, 'title' => 'Synthetic agreement', 'value' => '25',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addDays(60)->toDateString(), 'notice_days' => 10,
        ];
        $id = (int) $this->postJson($api, $payload)->assertCreated()->json('data.id');
        $second = (int) $this->postJson($api, $payload)->assertCreated()->json('data.id');
        $path = $api.'/'.$id;
        $transition = ['status' => 'active', 'reason' => 'Ready for review'];
        $this->postJson($path.'/transition', $transition)->assertAccepted();
        $approval = DB::table('procurement_contract_approvals')->where('contract_id', $id)->value('id');

        $this->post($path.'/attachments', ['file' => UploadedFile::fake()->createWithContent('spoof.pdf', '<html>not a PDF</html>')], ['Accept' => 'application/json'])->assertUnprocessable();
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        $attachment = (int) $this->post($path.'/attachments', ['file' => UploadedFile::fake()->createWithContent('terms.pdf', $pdf)], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('procurement_contract_approvals', ['id' => $approval, 'status' => 'superseded']);
        $record = DB::table('procurement_contract_attachments')->where('id', $attachment)->first();
        Storage::disk('local')->assertExists($record->storage_path);
        Storage::disk('public')->assertMissing($record->storage_path);
        $this->getJson($path.'/attachments')->assertOk()->assertJsonPath('data.0.name', 'terms.pdf')
            ->assertJsonMissingPath('data.0.storage_path')->assertJsonPath('data.0.sha256', hash('sha256', $pdf));
        $this->get($path.'/attachments/'.$attachment)->assertOk()->assertDownload('contract-attachment-'.$attachment.'.pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($api.'/'.$second.'/attachments/'.$attachment)->assertNotFound();

        $this->postJson($path.'/transition', $transition)->assertAccepted();
        $newApproval = DB::table('procurement_contract_approvals')->where('contract_id', $id)->where('status', 'pending')->value('id');
        $this->patchJson($path.'/attachments/'.$attachment.'/archive', ['reason' => 'Replaced draft version'])->assertOk();
        $this->assertDatabaseHas('procurement_contract_approvals', ['id' => $newApproval, 'status' => 'superseded']);
        $this->getJson($path.'/attachments')->assertOk()->assertJsonPath('data.0.archive_reason', 'Replaced draft version');
        $this->get($path.'/attachments/'.$attachment)->assertOk()->assertDownload();
        $this->getJson($path.'/history')->assertOk()->assertJsonFragment(['event' => 'attachment_added'])->assertJsonFragment(['event' => 'attachment_archived']);

        [$foreignOwner, $foreign] = $this->workspace('Other org');
        $this->getJson($path.'/attachments')->assertNotFound();
        $this->get($path.'/attachments/'.$attachment)->assertNotFound();
        $this->patchJson($path.'/attachments/'.$attachment.'/archive', ['reason' => 'Forbidden'])->assertNotFound();

        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson($path.'/attachments')->assertForbidden();
        $this->get($path.'/attachments/'.$attachment)->assertForbidden();

        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->patchJson($api.'/policy', ['activation_required' => false, 'reason' => 'Owner decision'])->assertOk();
        $this->postJson($path.'/transition', $transition)->assertOk();
        $this->post($path.'/attachments', ['file' => UploadedFile::fake()->createWithContent('terms.pdf', $pdf)], ['Accept' => 'application/json'])->assertUnprocessable();
        Storage::disk('local')->put($record->storage_path, 'changed content');
        $this->get($path.'/attachments/'.$attachment)->assertConflict();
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
