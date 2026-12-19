<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Workspace\WorkspacePermissions;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
        $id = $this->postJson('/api/procurement/tenders', [...$this->draft(), 'budget' => '210'])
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
            ->assertJsonPath('data.0.offers.0.total', null)
            ->assertJsonPath('data.0.decision_review', null)
            ->assertJsonMissingPath('data.0.offers.0.budget_variance');
        $first = collect($list->json('data.0.offers'))->firstWhere('supplier_id', $supplier);
        $second = collect($list->json('data.0.offers'))->firstWhere('supplier_id', $otherSupplier);

        $this->travel(2)->days();
        $this->postJson($base.'/close')->assertOk();
        $this->patchJson($base.'/offers/'.$first['id'].'/score', ['technical' => 95, 'delivery' => 90, 'warranty' => 80])->assertOk();
        $this->postJson($base.'/award', ['invitation_id' => $first['id'], 'reason' => 'Best value'])->assertUnprocessable();
        $this->patchJson($base.'/offers/'.$second['id'].'/score', ['technical' => 80, 'delivery' => 70, 'warranty' => 80])->assertOk();
        $review = $this->getJson('/api/procurement/tenders')->assertOk()->json('data.0');
        $this->assertSame(2, $review['decision_review']['evaluated']);
        $this->assertEquals([$first['id']], $review['decision_review']['top_invitation_ids']);
        $this->assertEquals(-10, collect($review['offers'])->firstWhere('id', $first['id'])['budget_variance']);
        $this->assertEquals(30, collect($review['offers'])->firstWhere('id', $second['id'])['budget_variance']);
        $this->postJson($base.'/award', ['invitation_id' => $first['id'], 'reason' => 'Best value'])->assertOk();
        $order = $this->postJson($base.'/purchase-order')->assertCreated()->json('data.id');
        $this->assertDatabaseHas('trade_documents', ['id' => $order, 'organization_id' => $organization->id, 'kind' => 'purchase_order', 'party_id' => $supplier, 'status' => 'draft', 'total' => 200]);
        $this->assertDatabaseHas('trade_document_lines', ['trade_document_id' => $order, 'quantity' => 2, 'unit_price' => 100]);
        $this->postJson($base.'/purchase-order')->assertUnprocessable();
        $this->assertDatabaseCount('trade_documents', 1);
    }

    public function test_department_budget_review_is_tenant_scoped_and_does_not_reveal_sealed_bids(): void
    {
        [$owner, $organization] = $this->workspace('owner');
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $department = DB::table('departments')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'Synthetic department', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $month = today()->format('Y-m');
        $api = '/api/procurement/tenders';
        $id = $this->postJson($api, [...$this->draft(), 'budget' => '200'])->assertCreated()->json('data.id');
        $path = $api.'/'.$id;
        $currency = DB::table('procurement_tenders')->where('id', $id)->value('currency');
        DB::table('department_budgets')->insert([
            'organization_id' => $organization->id, 'department_id' => $department, 'month' => $month.'-01',
            'currency' => $currency, 'amount' => 1000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cash_movements')->insert([
            'organization_id' => $organization->id, 'department_id' => $department, 'number' => 'BUDGET-X',
            'direction' => 'outgoing', 'category' => 'supplier_payment', 'status' => 'posted', 'method' => 'cash',
            'amount' => 300, 'currency' => $currency, 'movement_date' => today()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $supplier = $this->supplier('Budget supplier');
        $link = $this->postJson($path.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url');
        $this->postJson($path.'/publish')->assertOk();
        $this->postJson(parse_url($link, PHP_URL_PATH), $this->proposal('100'))->assertCreated();
        $query = '?department_id='.$department.'&month='.$month;
        $budget = $this->getJson($path.'/budget-review'.$query)->assertOk()->assertJsonCount(0, 'data.offers')->json('data');
        $this->assertEquals(700, $budget['remaining_before_other_commitments']);
        $this->assertEquals(500, $budget['remaining_after_tender_budget']);

        $this->travel(2)->days();
        $this->postJson($path.'/close')->assertOk();
        $closed = $this->getJson($path.'/budget-review'.$query)->assertOk()->assertJsonCount(1, 'data.offers')->json('data');
        $this->assertEquals(500, $closed['offers'][0]['remaining_after_offer']);

        [$other, $foreign] = $this->workspace('owner');
        $otherDepartment = DB::table('departments')->insertGetId([
            'organization_id' => $foreign->id, 'name' => 'Other department', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->getJson($path.'/budget-review?department_id='.$otherDepartment.'&month='.$month)->assertNotFound();
        $this->actingAs($other)->withSession([OrganizationAccess::SESSION_KEY => $foreign->id]);
        $this->getJson($path.'/budget-review'.$query)->assertNotFound();
    }

    public function test_ai_tender_review_requires_consent_and_never_sends_sealed_offers_or_supplier_identity(): void
    {
        [$owner, $organization] = $this->workspace('owner');
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        config([
            'ai.enabled' => true, 'ai.default_provider' => 'openai', 'ai.fallback_providers' => [],
            'ai.providers' => [
                'openai' => [
                    'driver' => 'openai_compatible', 'label' => 'OpenAI', 'base_url' => 'https://ai.example.test',
                    'chat_path' => '/v1/chat/completions', 'model' => 'tender-test-model',
                    'max_tokens_field' => 'max_tokens', 'max_output_tokens' => 1800,
                    'auth' => ['mode' => 'api_key', 'api_key' => 'server-only-key'],
                ],
            ],
        ]);
        Http::fake(['https://ai.example.test/*' => Http::response([
            'model' => 'tender-test-model', 'choices' => [['message' => ['content' => 'Synthetic review requiring human verification.']]],
            'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 12, 'total_tokens' => 52],
        ])]);
        $supplier = $this->supplier('PRIVATE-SUPPLIER-IDENTITY');
        $api = '/api/procurement/tenders';
        $id = $this->postJson($api, $this->draft())->assertCreated()->json('data.id');
        $path = $api.'/'.$id;
        $this->postJson($path.'/ai-review', ['mode' => 'draft'])->assertUnprocessable()->assertJsonValidationErrors('consent');
        $this->postJson($path.'/ai-review', ['mode' => 'draft', 'consent' => true])
            ->assertOk()->assertJsonPath('data.analysis', 'Synthetic review requiring human verification.');
        $link = $this->postJson($path.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url');
        $this->postJson($path.'/publish')->assertOk();
        $this->postJson(parse_url($link, PHP_URL_PATH), [...$this->proposal('75'), 'technical' => 'PRIVATE-TECHNICAL-TEXT'])->assertCreated();
        $this->postJson($path.'/ai-review', ['mode' => 'comparison', 'consent' => true])->assertUnprocessable();
        Http::assertSentCount(1);
        $this->travel(2)->days();
        $this->postJson($path.'/close')->assertOk();
        $this->postJson($path.'/ai-review', ['mode' => 'comparison', 'consent' => true])
            ->assertOk()->assertJsonPath('data.offer_labels.0.label', 'Offer 1');
        Http::assertSentCount(2);
        Http::assertSent(function ($request): bool {
            $body = json_encode($request->data(), JSON_THROW_ON_ERROR);

            return str_contains($body, 'Offer 1') && ! str_contains($body, 'PRIVATE-SUPPLIER-IDENTITY')
                && ! str_contains($body, 'PRIVATE-TECHNICAL-TEXT');
        });
        $this->assertDatabaseHas('procurement_tenders', ['id' => $id, 'status' => 'closed', 'winning_invitation_id' => null]);
        $this->assertDatabaseCount('trade_documents', 0);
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
            ->assertJsonPath('data.0.pending_approval', null)
            ->assertJsonPath('data.0.decision_review', null)
            ->assertJsonMissingPath('data.0.offers.0.budget_variance');
    }

    public function test_current_stock_review_is_permission_gated_and_not_a_purchase_commitment(): void
    {
        [$owner, $organization] = $this->workspace('owner');
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $product = Product::factory()->create(['type' => 'product', 'name' => 'Tracked product', 'unit' => 'piece', 'track_inventory' => true]);
        $warehouse = Warehouse::create(['code' => 'MAIN', 'name' => 'Main', 'is_default' => true]);
        DB::table('inventory_balances')->insert([
            'organization_id' => $organization->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
            'on_hand' => 10, 'reserved' => 3, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $api = '/api/procurement/tenders';
        $this->postJson($api, [...$this->draft(), 'items' => [
            ['description' => 'Tracked product', 'product_id' => $product->id, 'quantity' => '12'],
        ]])->assertCreated();
        $row = $this->getJson($api)->assertOk()->json('data.0.stock_review.0');
        $this->assertEquals(7, $row['available']);
        $this->assertEquals(12, $row['requested']);
        $this->assertSame('piece', $row['current_unit']);
        $this->assertDatabaseCount('trade_documents', 0);

        $viewer = User::factory()->create();
        $organization->users()->attach($viewer->id, ['role' => 'employee']);
        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'Tender viewer', 'base_role' => 'employee',
            'is_custom' => true, 'permissions' => json_encode(['finance.tenders.view'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('memberships')->where('organization_id', $organization->id)->where('user_id', $viewer->id)
            ->update(['workspace_role_id' => $role]);
        WorkspacePermissions::flushCustomCache();
        $this->actingAs($viewer)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson($api)->assertOk()->assertJsonPath('data.0.stock_review', null);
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
