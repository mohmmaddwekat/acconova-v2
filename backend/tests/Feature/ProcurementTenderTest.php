<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcurementTenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_sealed_tender_can_be_awarded_and_converted_once(): void
    {
        [$owner, $organization] = $this->workspace('owner');
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $supplier = $this->supplier('Supplier One');
        $otherSupplier = $this->supplier('Supplier Two');
        $id = $this->postJson('/api/procurement/tenders', $this->draft())
            ->assertCreated()->json('data.id');
        $base = '/api/procurement/tenders/'.$id;
        $link = $this->postJson($base.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url');
        $otherLink = $this->postJson($base.'/invite', ['supplier_id' => $otherSupplier])->assertCreated()->json('data.url');
        $this->assertDatabaseMissing('procurement_tender_invitations', ['token_hash' => basename($link)]);
        $this->postJson($base.'/publish')->assertOk();
        $this->postJson($base.'/close')->assertUnprocessable();

        $this->app['auth']->guard()->logout();
        $this->postJson(parse_url($link, PHP_URL_PATH), $this->proposal('100'))
            ->assertCreated();
        $this->postJson(parse_url($link, PHP_URL_PATH), $this->proposal('1'))
            ->assertUnprocessable();
        $this->postJson(parse_url($otherLink, PHP_URL_PATH), $this->proposal('120'))
            ->assertCreated();

        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $list = $this->getJson('/api/procurement/tenders')->assertOk()
            ->assertJsonPath('data.0.offers.0.proposal', null)
            ->assertJsonPath('data.0.offers.0.total', null);
        $first = collect($list->json('data.0.offers'))->firstWhere('supplier_id', $supplier);
        $second = collect($list->json('data.0.offers'))->firstWhere('supplier_id', $otherSupplier);

        $this->travel(2)->days();
        $this->postJson($base.'/close')->assertOk();
        $this->patchJson($base.'/offers/'.$first['id'].'/score', ['technical' => 95, 'delivery' => 90, 'warranty' => 80])->assertOk();
        $this->postJson($base.'/award', ['invitation_id' => $first['id'], 'reason' => 'Best value'])->assertUnprocessable();
        $this->patchJson($base.'/offers/'.$second['id'].'/score', ['technical' => 80, 'delivery' => 70, 'warranty' => 80])->assertOk();
        $this->postJson($base.'/award', ['invitation_id' => $first['id'], 'reason' => 'Best value'])->assertOk();
        $order = $this->postJson($base.'/purchase-order')->assertCreated()->json('data.id');
        $this->assertDatabaseHas('trade_documents', ['id' => $order, 'organization_id' => $organization->id, 'kind' => 'purchase_order', 'party_id' => $supplier, 'status' => 'draft', 'total' => 200]);
        $this->assertDatabaseHas('trade_document_lines', ['trade_document_id' => $order, 'quantity' => 2, 'unit_price' => 100]);
        $this->postJson($base.'/purchase-order')->assertUnprocessable();
        $this->assertDatabaseCount('trade_documents', 1);
    }

    public function test_tenders_are_tenant_scoped_and_staff_cannot_manage_them(): void
    {
        [$owner, $organization] = $this->workspace('owner');
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $id = $this->postJson('/api/procurement/tenders', $this->draft())->assertCreated()->json('data.id');

        [$otherOwner, $otherOrganization] = $this->workspace('owner');
        $this->actingAs($otherOwner)->withSession([OrganizationAccess::SESSION_KEY => $otherOrganization->id]);
        $this->getJson('/api/procurement/tenders')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/procurement/tenders/'.$id.'/cancel')->assertNotFound();

        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson('/api/procurement/tenders')->assertForbidden();
        $this->postJson('/api/procurement/tenders', $this->draft())->assertForbidden();
    }

    public function test_invalid_weights_and_foreign_suppliers_are_rejected(): void
    {
        [$owner, $organization] = $this->workspace('owner');
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson('/api/procurement/tenders', [...$this->draft(), 'weights' => ['price' => 10, 'technical' => 30, 'delivery' => 20, 'warranty' => 10]])
            ->assertUnprocessable()->assertJsonValidationErrors('weights');
        $id = $this->postJson('/api/procurement/tenders', $this->draft())->assertCreated()->json('data.id');

        [$otherOwner, $otherOrganization] = $this->workspace('owner');
        $this->actingAs($otherOwner)->withSession([OrganizationAccess::SESSION_KEY => $otherOrganization->id]);
        $supplier = $this->supplier('Foreign supplier');
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson('/api/procurement/tenders/'.$id.'/invite', ['supplier_id' => $supplier])->assertNotFound();
    }

    public function test_an_approved_requisition_can_only_feed_one_active_tender(): void
    {
        [$owner, $organization] = $this->workspace('owner');
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $requisition = $this->postJson('/api/purchase-requisitions', [
            'description' => 'Required spare part', 'quantity' => 7,
        ])->assertCreated()->json('data.id');
        $payload = [...$this->draft(), 'requisition_id' => $requisition];
        $this->postJson('/api/procurement/tenders', $payload)->assertUnprocessable();
        $this->patchJson('/api/purchase-requisitions/'.$requisition.'/review', ['decision' => 'approved'])->assertOk();
        $id = $this->postJson('/api/procurement/tenders', $payload)->assertCreated()->json('data.id');
        $this->getJson('/api/procurement/tenders')->assertOk()->assertJsonPath('data.0.items.0.description', 'Required spare part');
        $this->postJson('/api/procurement/tenders', $payload)->assertUnprocessable();
        $this->postJson('/api/purchase-requisitions/'.$requisition.'/convert')->assertUnprocessable();
        $this->postJson('/api/procurement/tenders/'.$id.'/cancel')->assertOk();
        $this->postJson('/api/procurement/tenders', $payload)->assertCreated();
    }

    public function test_configurable_independent_tender_publish_and_award_approvals(): void
    {
        [$owner, $organization] = $this->workspace('owner');
        $reviewer = User::factory()->create();
        $organization->users()->attach($reviewer->id, ['role' => 'admin']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $api = '/api/procurement/tenders';
        $policy = ['publish_required' => true, 'award_required' => true, 'reason' => 'Independent controls'];
        $this->patchJson($api.'/policy', $policy)->assertOk();
        $supplier = $this->supplier('Synthetic supplier');
        $id = $this->postJson($api, $this->draft())->assertCreated()->json('data.id');
        $path = $api.'/'.$id;
        $link = $this->postJson($path.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url');
        $this->postJson($path.'/publish')->assertUnprocessable();
        $request = ['reason' => 'Ready for release'];
        $decision = ['decision' => 'approved', 'reason' => 'Checked'];
        $first = $this->postJson($path.'/publish', $request)->assertAccepted()->assertJsonPath('approval_pending', true)->json('data.id');
        $this->postJson($path.'/approvals/'.$first.'/review', $decision)->assertForbidden();
        $this->getJson($api)->assertOk()->assertJsonPath('data.0.status', 'draft');
        $this->postJson(parse_url($link, PHP_URL_PATH), $this->proposal('100'))->assertUnprocessable();
        $this->patchJson($path, [...$this->draft(), 'requirements' => 'Revised specification'])->assertOk();
        $this->assertDatabaseHas('procurement_tender_approvals', ['id' => $first, 'status' => 'superseded']);
        $second = $this->postJson($path.'/publish', $request)->assertAccepted()->json('data.id');
        $this->actingAs($reviewer)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson($path.'/approvals/'.$first.'/review', $decision)->assertUnprocessable();
        $this->postJson($path.'/approvals/'.$second.'/review', $decision)->assertOk();
        $this->assertDatabaseHas('procurement_tenders', ['id' => $id, 'status' => 'open']);

        $this->postJson(parse_url($link, PHP_URL_PATH), $this->proposal('100'))->assertCreated();
        $this->getJson($api)->assertOk()->assertJsonPath('data.0.offers.0.total', null);
        $invitation = $this->getJson($api)->assertOk()->json('data.0.offers.0.id');
        $this->travel(2)->days();
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson($path.'/close')->assertOk();
        $score = ['technical' => 90, 'delivery' => 90, 'warranty' => 90];
        $this->patchJson($path.'/offers/'.$invitation.'/score', $score)->assertOk();
        $award = ['invitation_id' => $invitation, 'reason' => 'Documented value'];
        $third = $this->postJson($path.'/award', $award)->assertAccepted()->json('data.id');
        $this->assertDatabaseHas('procurement_tenders', ['id' => $id, 'status' => 'closed', 'winning_invitation_id' => null]);
        $this->postJson($path.'/purchase-order')->assertUnprocessable();
        $this->patchJson($path.'/offers/'.$invitation.'/score', [...$score, 'technical' => 80])->assertOk();
        $this->assertDatabaseHas('procurement_tender_approvals', ['id' => $third, 'status' => 'superseded']);
        $fourth = $this->postJson($path.'/award', $award)->assertAccepted()->json('data.id');
        $this->actingAs($reviewer)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson($path.'/approvals/'.$fourth.'/review', ['decision' => 'rejected', 'reason' => 'Reassess'])->assertOk();
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $fifth = $this->postJson($path.'/award', $award)->assertAccepted()->json('data.id');
        $this->patchJson($api.'/policy', [...$policy, 'publish_required' => false])->assertOk();
        $this->assertDatabaseHas('procurement_tender_approvals', ['id' => $fifth, 'status' => 'superseded']);
        $sixth = $this->postJson($path.'/award', $award)->assertAccepted()->json('data.id');

        [$foreign, $foreignOrg] = $this->workspace('owner');
        $this->actingAs($foreign)->withSession([OrganizationAccess::SESSION_KEY => $foreignOrg->id]);
        $this->getJson($api)->assertOk()->assertJsonPath('approval_policy.award_required', false);
        $this->getJson($path.'/approvals')->assertNotFound();
        $this->postJson($path.'/approvals/'.$sixth.'/review', $decision)->assertNotFound();

        $this->actingAs($reviewer)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson($path.'/approvals/'.$sixth.'/review', $decision)->assertOk();
        $this->postJson($path.'/approvals/'.$sixth.'/review', $decision)->assertUnprocessable();
        $this->assertDatabaseHas('procurement_tenders', ['id' => $id, 'status' => 'awarded', 'winning_invitation_id' => $invitation, 'awarded_by' => $reviewer->id]);
        $this->getJson($path.'/approvals')->assertOk()->assertJsonPath('data.0.status', 'approved');
        $this->getJson($api.'/policy/history')->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseCount('trade_documents', 0);
        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson($path.'/approvals')->assertForbidden();
        $this->patchJson($api.'/policy', $policy)->assertForbidden();
        $this->postJson($path.'/approvals/'.$sixth.'/review', $decision)->assertForbidden();
    }

    public function test_cancelled_sealed_award_history_does_not_reveal_the_bid(): void
    {
        [$owner, $organization] = $this->workspace('owner');
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $api = '/api/procurement/tenders';
        $this->patchJson($api.'/policy', ['publish_required' => false, 'award_required' => true, 'reason' => 'Review awards'])->assertOk();
        $supplier = $this->supplier('Synthetic supplier');
        $id = $this->postJson($api, $this->draft())->assertCreated()->json('data.id');
        $path = $api.'/'.$id;
        $link = $this->postJson($path.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url');
        $this->postJson($path.'/publish')->assertOk();
        $this->postJson(parse_url($link, PHP_URL_PATH), $this->proposal('100'))->assertCreated();
        $invitation = $this->getJson($api)->assertOk()->json('data.0.offers.0.id');
        $this->travel(2)->days();
        $this->postJson($path.'/close')->assertOk();
        $this->patchJson($path.'/offers/'.$invitation.'/score', ['technical' => 90, 'delivery' => 90, 'warranty' => 90])->assertOk();
        $approval = $this->postJson($path.'/award', ['invitation_id' => $invitation, 'reason' => 'Confidential price detail 100'])->assertAccepted()->json('data.id');
        $this->postJson($path.'/cancel')->assertOk();
        $this->getJson($path.'/approvals')->assertOk()->assertJsonPath('data.0.id', $approval)
            ->assertJsonPath('data.0.status', 'superseded')->assertJsonPath('data.0.request_reason', null)
            ->assertJsonPath('data.0.invitation_id', null)->assertJsonPath('data.0.review_reason', null);
        $this->getJson($api)->assertOk()->assertJsonPath('data.0.offers.0.total', null)
            ->assertJsonPath('data.0.pending_approval', null);
    }

    private function workspace(string $role): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => fake()->company()]);
        $organization->users()->attach($user->id, ['role' => $role]);

        return [$user, $organization];
    }

    private function supplier(string $name): int
    {
        return (int) $this->postJson('/api/parties', ['type' => 'company', 'company_name' => $name, 'roles' => ['supplier']])->assertCreated()->json('data.id');
    }

    private function draft(): array
    {
        return [
            'type' => 'rfp', 'title' => 'Machine', 'requirements' => 'Install equipment',
            'deadline' => today()->toDateString(), 'sealed' => true,
            'items' => [['description' => 'Equipment', 'quantity' => '2']],
            'weights' => ['price' => 40, 'technical' => 30, 'delivery' => 20, 'warranty' => 10],
        ];
    }

    private function proposal(string $price): array
    {
        return ['unit_prices' => [$price], 'technical' => 'Installation included', 'delivery_days' => 7, 'warranty_months' => 12, 'payment_terms' => 'Net 30'];
    }
}
