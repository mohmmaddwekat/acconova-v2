<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\Workspace\WorkspacePermissions;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BusinessAdvisorTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Http::preventStrayRequests(false);

        parent::tearDown();
    }

    public function test_evidence_and_ai_review_are_tenant_scoped_and_read_only(): void
    {
        [$foreign, $otherOrganization] = $this->workspace('owner', 'Other workspace');
        $this->actingInWorkspace($foreign, $otherOrganization);
        $this->invoice('98.76');
        $this->order($otherOrganization, 'FOREIGN-ORDER', 9999, 'ILS');

        [$owner, $organization] = $this->workspace('owner', 'My workspace');
        $this->actingInWorkspace($owner, $organization);
        $this->invoice('12.34');
        $this->order($organization, 'PRIVATE-ORDER-ILS', 20, 'ILS');
        $this->order($organization, 'PRIVATE-ORDER-USD', 10, 'USD');
        $period = ['from' => today()->subDays(2)->toDateString(), 'to' => today()->toDateString(), 'focus' => 'sales'];

        Http::preventStrayRequests();
        $this->getJson('/api/ai/business-advisor?'.http_build_query($period))
            ->assertOk()
            ->assertJsonPath('data.blocks.0.key', 'sales')
            ->assertJsonPath('data.blocks.0.metrics.0.current', 1)
            ->assertJsonPath('data.blocks.0.metrics.1.current', 12.34)
            ->assertJsonPath('data.blocks.0.metrics.1.previous', 0)
            ->assertJsonPath('data.previous_to', today()->subDays(3)->toDateString())
            ->assertJsonCount(6, 'data.blocks')
            ->assertJsonPath('data.blocks.4.key', 'sales_order_flow')
            ->assertJsonPath('data.blocks.4.timing', 'current')
            ->assertJsonPath('data.blocks.4.metrics.0.current', 2)
            ->assertJsonPath('data.blocks.4.metrics.2.current', 2)
            ->assertJsonPath('data.blocks.4.metrics.6.unit', 'ILS')
            ->assertJsonPath('data.blocks.4.metrics.6.current', 200)
            ->assertJsonPath('data.blocks.4.metrics.10.unit', 'USD')
            ->assertJsonPath('data.blocks.4.metrics.10.current', 100)
            ->assertJsonPath('data.blocks.5.key', 'sales_margin_evidence')
            ->assertJsonPath('data.blocks.5.metrics.0.current', 12.34)
            ->assertJsonPath('data.blocks.5.metrics.2.current', 1)
            ->assertJsonCount(4, 'data.blocks.5.metrics');

        Http::assertNothingSent();
        $this->configureProvider();
        Http::fake([
            'https://ai.example.test/*' => Http::response([
                'model' => 'advisor-test-model',
                'choices' => [['message' => ['content' => 'Review of recorded sales.']]],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 12, 'total_tokens' => 52],
            ]),
        ]);

        $this->postJson('/api/ai/business-advisor', $period + ['goal' => 'Improve collections.', 'language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.analysis', 'Review of recorded sales.')
            ->assertJsonPath('data.total_tokens', 52)
            ->assertJsonPath('data.evidence.blocks.0.metrics.1.current', 12.34);

        Http::assertSentCount(1);
        Http::assertSent(function ($request): bool {
            $body = json_encode($request['messages'], JSON_THROW_ON_ERROR);

            return str_contains($body, '12.34')
                && ! str_contains($body, '98.76')
                && ! str_contains($body, 'Confidential customer name')
                && ! str_contains($body, 'PRIVATE-ORDER')
                && ! str_contains($body, 'FOREIGN-ORDER')
                && ! str_contains($body, '99990')
                && str_contains($body, 'read-only business advisor');
        });
        $this->assertDatabaseCount('financial_documents', 2);
        $this->assertDatabaseHas('ai_messages', ['organization_id' => $organization->id, 'role' => 'assistant', 'total_tokens' => 52]);
    }

    public function test_analysis_errors_keep_their_codes_and_messages(): void
    {
        [$owner, $organization] = $this->workspace('owner', 'Advisor errors');
        $this->actingInWorkspace($owner, $organization);
        $period = ['from' => today()->subDays(2)->toDateString(), 'to' => today()->toDateString(), 'focus' => 'sales'];
        Http::preventStrayRequests();

        config(['ai.enabled' => false, 'ai.providers' => []]);
        $this->postJson('/api/ai/business-advisor', $period)
            ->assertStatus(503)
            ->assertExactJson(['message' => 'The AI service is not configured.', 'code' => 'AI_UNAVAILABLE']);

        $this->configureProvider();
        Http::fake(['https://ai.example.test/*' => Http::response(['error' => 'boom'], 500)]);
        $this->postJson('/api/ai/business-advisor', $period)
            ->assertStatus(502)
            ->assertExactJson(['message' => 'The AI service is temporarily unavailable.', 'code' => 'AI_UNAVAILABLE']);
    }

    public function test_inbound_pipeline_evidence_uses_aggregates_and_rechecks_its_source_permission(): void
    {
        [$foreign, $other] = $this->workspace('owner', 'Foreign inbound workspace');
        $this->actingInWorkspace($foreign, $other);
        $api = '/api/operations/pipeline';
        $request = [
            'title' => 'PRIVATE-FOREIGN-RFP', 'request_kind' => 'rfp',
            'external_reference' => 'FOREIGN-REF', 'received_on' => today()->subDays(2)->toDateString(),
            'response_due_on' => today()->subDay()->toDateString(), 'currency' => 'ILS', 'expected_value' => 98765,
        ];
        $this->postJson($api, $request)->assertCreated();

        [$owner, $organization] = $this->workspace('owner', 'Synthetic inbound workspace');
        $this->actingInWorkspace($owner, $organization);
        $this->postJson($api, array_replace($request, ['title' => 'PRIVATE-RFP', 'external_reference' => 'PRIVATE-REF', 'expected_value' => 100]))->assertCreated();
        $this->postJson($api, ['title' => 'PRIVATE-USD', 'expected_value' => 25, 'currency' => 'USD'])->assertCreated();
        DB::table('sales_opportunities')->insert(['organization_id' => $organization->id, 'title' => 'Legacy unknown', 'stage' => 'prospect', 'expected_value' => 5000, 'created_at' => now(), 'updated_at' => now()]);

        $author = User::factory()->create();
        $organization->users()->attach($author->id, ['role' => 'admin']);
        $this->actingInWorkspace($author, $organization);
        $period = ['from' => today()->subDays(3)->toDateString(), 'to' => today()->toDateString(), 'focus' => 'sales', 'language' => 'en'];
        $advisor = '/api/ai/business-advisor';
        $blocks = collect($this->getJson($advisor.'?'.http_build_query($period))->assertOk()->json('data.blocks'))->keyBy('key');
        $metrics = collect($blocks['sales_pipeline_current']['metrics']);
        $this->assertEquals(1, $metrics->firstWhere('key', 'inbound_overdue_response')['current']);
        $this->assertEquals(1, $metrics->firstWhere('key', 'pipeline_unknown_currency')['current']);
        $values = $metrics->where('key', 'pipeline_expected_value')->keyBy('unit');
        $this->assertEquals(100, $values['ILS']['current']);
        $this->assertEquals(25, $values['USD']['current']);
        $this->assertStringNotContainsString('PRIVATE-REF', json_encode($blocks, JSON_THROW_ON_ERROR));

        $this->configureProvider();
        Http::fake(['https://ai.example.test/*' => Http::response([
            'model' => 'advisor-test-model', 'choices' => [['message' => ['content' => 'Synthetic pipeline review.']]],
            'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 12, 'total_tokens' => 52],
        ])]);
        $id = (int) $this->postJson($advisor, $period + ['save_review' => true])->assertOk()->json('data.review_id');
        $this->assertGreaterThan(0, $id);
        Http::assertSent(function ($request): bool {
            $body = json_encode($request['messages'], JSON_THROW_ON_ERROR);

            return str_contains($body, 'inbound_overdue_response')
                && ! str_contains($body, 'PRIVATE-RFP')
                && ! str_contains($body, 'FOREIGN-REF')
                && ! str_contains($body, '98765');
        });
        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'AI reviewer without pipeline', 'base_role' => 'employee', 'is_custom' => true,
            'permissions' => json_encode(['ai.assistant.use', 'ai.business_data.use', 'ai.business_advisor.history', 'finance.sales.view', 'operations.sales_orders.view', 'reports.view'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('memberships')->where('organization_id', $organization->id)->where('user_id', $author->id)->update(['role' => 'employee', 'workspace_role_id' => $role]);
        WorkspacePermissions::flushCustomCache();
        $this->actingInWorkspace($author, $organization);
        $this->getJson($advisor.'/history/'.$id)->assertForbidden();
    }

    public function test_focus_and_period_are_validated_and_employee_cannot_read_sales(): void
    {
        [$owner, $organization] = $this->workspace('owner', 'Validation workspace');
        $this->actingInWorkspace($owner, $organization);
        $this->getJson('/api/ai/business-advisor?'.http_build_query([
            'from' => today()->subDays(365)->toDateString(), 'to' => today()->toDateString(), 'focus' => 'all',
        ]))->assertUnprocessable();

        [$employee, $otherOrganization] = $this->workspace('employee', 'Restricted workspace');
        $this->actingInWorkspace($employee, $otherOrganization);
        $response = $this->getJson('/api/ai/business-advisor?'.http_build_query([
            'from' => today()->toDateString(), 'to' => today()->toDateString(), 'focus' => 'sales',
        ]));
        if ($response->status() === 200) {
            $this->assertEmpty(collect($response->json('data.blocks'))->whereIn('key', ['sales', 'sales_overdue', 'sales_order_flow']));
        } else {
            $response->assertForbidden();
        }
    }

    public function test_saved_review_is_opt_in_encrypted_private_and_source_permissions_are_rechecked(): void
    {
        [$owner, $organization] = $this->workspace('owner', 'Saved review workspace');
        $this->actingInWorkspace($owner, $organization);
        $this->invoice('12.34');

        // Use a mutable non-owner membership to exercise permission revocation.
        $author = User::factory()->create();
        $organization->users()->attach($author->id, ['role' => 'admin']);
        $this->actingInWorkspace($author, $organization);
        $period = ['from' => today()->toDateString(), 'to' => today()->toDateString(), 'focus' => 'sales', 'language' => 'en'];
        $this->configureProvider();
        Http::fake([
            'https://ai.example.test/*' => Http::response([
                'model' => 'advisor-test-model',
                'choices' => [['message' => ['content' => 'Sensitive synthetic review.']]],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 12, 'total_tokens' => 52],
            ]),
        ]);
        $api = '/api/ai/business-advisor';
        $this->postJson($api, $period)->assertOk()->assertJsonPath('data.review_id', null);
        $this->assertDatabaseCount('business_advisor_reviews', 0);
        $id = (int) $this->postJson($api, $period + ['save_review' => true])->assertOk()->json('data.review_id');
        $this->assertGreaterThan(0, $id);
        $row = DB::table('business_advisor_reviews')->where('id', $id)->first();
        $this->assertStringNotContainsString('Sensitive synthetic review', $row->encrypted_payload);
        $this->assertStringNotContainsString('12.34', $row->encrypted_payload);
        $this->getJson($api.'/history')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->getJson($api.'/history/'.$id)->assertOk()->assertJsonPath('data.analysis', 'Sensitive synthetic review.')
            ->assertJsonPath('data.evidence.blocks.0.metrics.1.current', 12.34);
        $this->assertDatabaseHas('business_advisor_review_events', ['review_id' => $id, 'actor_id' => $author->id, 'action' => 'opened']);

        $plan = [
            'title' => 'Sensitive synthetic follow-up', 'owner_role' => 'Finance lead',
            'due_on' => today()->addDays(7)->toDateString(), 'kpi' => 'Verify outstanding balances',
        ];
        $actionsApi = $api.'/history/'.$id.'/actions';
        $actionId = $this->postJson($actionsApi, $plan)->assertCreated()
            ->assertJsonPath('data.0.status', 'planned')->json('data.0.id');
        $this->patchJson($actionsApi.'/'.$actionId, ['status' => 'done'])->assertUnprocessable()->assertJsonValidationErrors('progress_note');
        $this->patchJson($actionsApi.'/'.$actionId, ['status' => 'done', 'progress_note' => 'Synthetic measured result'])
            ->assertOk()->assertJsonPath('data.0.status', 'done');
        $this->getJson($api.'/history/'.$id)->assertOk()->assertJsonPath('data.actions.0.title', $plan['title'])
            ->assertJsonPath('data.actions.0.progress_note', 'Synthetic measured result');
        $encrypted = DB::table('business_advisor_reviews')->where('id', $id)->value('encrypted_payload');
        $this->assertStringNotContainsString($plan['title'], $encrypted);
        $this->assertDatabaseHas('business_advisor_review_events', ['review_id' => $id, 'actor_id' => $author->id, 'action' => 'action_updated']);

        $colleague = User::factory()->create();
        $organization->users()->attach($colleague->id, ['role' => 'admin']);
        $this->actingInWorkspace($colleague, $organization);
        $this->getJson($api.'/history')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($api.'/history/'.$id)->assertNotFound();
        $this->postJson($actionsApi, $plan)->assertNotFound();
        $this->patchJson($actionsApi.'/'.$actionId, ['status' => 'planned'])->assertNotFound();
        $this->deleteJson($api.'/history/'.$id)->assertNotFound();

        $other = Organization::create(['name' => 'Other review organization']);
        $other->users()->attach($author->id, ['role' => 'owner']);
        $this->actingInWorkspace($author, $other);
        $this->getJson($api.'/history/'.$id)->assertNotFound();

        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'Restricted AI history', 'base_role' => 'employee', 'is_custom' => true,
            'permissions' => json_encode(['ai.assistant.use', 'ai.business_data.use', 'ai.business_advisor.history'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('memberships')->where('organization_id', $organization->id)->where('user_id', $author->id)
            ->update(['role' => 'employee', 'workspace_role_id' => $role]);
        WorkspacePermissions::flushCustomCache();
        $this->actingInWorkspace($author, $organization);
        $this->getJson($api.'/history')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($api.'/history/'.$id)->assertForbidden();
        $this->postJson($actionsApi, $plan)->assertForbidden();
        $this->patchJson($actionsApi.'/'.$actionId, ['status' => 'planned'])->assertForbidden();
        Http::assertSentCount(2);

        // Even after losing source permissions, the creator may remove the saved
        // record without reading it again; the audit retains only the event.
        $this->deleteJson($api.'/history/'.$id)->assertOk();
        $this->assertDatabaseMissing('business_advisor_reviews', ['id' => $id]);
        $this->assertDatabaseHas('business_advisor_review_events', ['review_id' => $id, 'actor_id' => $author->id, 'action' => 'deleted']);
        $this->assertDatabaseCount('financial_documents', 1);
    }

    public function test_contract_portfolio_evidence_is_current_aggregate_and_saved_access_is_rechecked(): void
    {
        [$foreign, $other] = $this->workspace('owner', 'Other contract organization');
        $this->actingInWorkspace($foreign, $other);
        $this->contract($other, 'FOREIGN-CONTRACT', 'ILS', 99999, 'active', today()->subDay()->toDateString());

        [$owner, $organization] = $this->workspace('owner', 'Contract workspace');
        $this->actingInWorkspace($owner, $organization);
        $ils = $this->contract($organization, 'PRIVATE-CONTRACT-ILS', 'ILS', 120, 'active', today()->addDays(4)->toDateString());
        $this->contract($organization, 'PRIVATE-CONTRACT-USD', 'USD', 50, 'active', today()->subDay()->toDateString());
        $cancelled = $this->contract($organization, 'PRIVATE-CANCELLED', 'ILS', 900, 'cancelled', today()->subDay()->toDateString());
        foreach ([[$ils, 'pending'], [$ils, 'completed'], [$cancelled, 'pending']] as [$contract, $status]) {
            DB::table('procurement_contract_obligations')->insert([
                'organization_id' => $organization->id, 'contract_id' => $contract, 'title' => 'PRIVATE obligation',
                'due_on' => today()->subDay()->toDateString(), 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $author = User::factory()->create();
        $organization->users()->attach($author->id, ['role' => 'admin']);
        $this->actingInWorkspace($author, $organization);
        // Even a past period does not change the current active portfolio.
        $period = ['from' => today()->subDays(30)->toDateString(), 'to' => today()->subDays(20)->toDateString(), 'focus' => 'procurement'];
        $api = '/api/ai/business-advisor';
        Http::preventStrayRequests();
        $evidence = $this->getJson($api.'?'.http_build_query($period))->assertOk()->json('data');
        $block = collect($evidence['blocks'])->firstWhere('key', 'contracts_current');
        $this->assertSame('current', $block['timing']);
        $this->assertSame('/app/reports/procurement-contracts?basis=portfolio&status=active', $block['source']);
        $this->assertEquals([2, 2, 1, 1, 120, 50], array_column($block['metrics'], 'current'));
        $this->assertSame(['contracts', 'contracts', 'contracts', 'obligations', 'ILS', 'USD'], array_column($block['metrics'], 'unit'));
        $this->assertSame([null, null, null, null, null, null], array_column($block['metrics'], 'previous'));
        $this->assertContains('overdue_contract_obligations', array_column($evidence['signals'], 'type'));
        $this->assertStringNotContainsString('PRIVATE', json_encode($evidence, JSON_THROW_ON_ERROR));
        Http::assertNothingSent();

        $report = $this->getJson('/api/reports/procurement-contracts?basis=portfolio&status=active&'.http_build_query($period))
            ->assertOk()->assertJsonPath('data.totals.contracts', 2)->assertJsonPath('data.totals.overdue_active', 1)->json('data');
        $this->assertEquals([120, 50], array_column($report['currencies'], 'value'));
        $this->configureProvider();
        Http::fake(['https://ai.example.test/*' => Http::response([
            'model' => 'advisor-test-model',
            'choices' => [['message' => ['content' => 'Inspect renewal and overdue obligations.']]],
            'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 12, 'total_tokens' => 52],
        ])]);
        $id = (int) $this->postJson($api, $period + ['language' => 'en', 'save_review' => true])->assertOk()->json('data.review_id');
        $this->assertGreaterThan(0, $id);
        Http::assertSent(function ($request): bool {
            $body = json_encode($request['messages'], JSON_THROW_ON_ERROR);

            return str_contains($body, 'contract_overdue_obligations')
                && ! str_contains($body, 'PRIVATE')
                && ! str_contains($body, 'FOREIGN-CONTRACT')
                && ! str_contains($body, '99999');
        });
        $this->getJson($api.'/history/'.$id)->assertOk();

        $permissions = ['ai.assistant.use', 'ai.business_data.use', 'ai.business_advisor.history', 'reports.view',
            'finance.contracts.view', 'finance.purchases.view', 'finance.tenders.view', 'operations.purchase_orders.view'];
        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'No contract report', 'base_role' => 'employee', 'is_custom' => true,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('memberships')->where('organization_id', $organization->id)->where('user_id', $author->id)
            ->update(['role' => 'employee', 'workspace_role_id' => $role]);
        WorkspacePermissions::flushCustomCache();
        $this->actingInWorkspace($author, $organization);
        $limited = $this->getJson($api.'?'.http_build_query($period))->assertOk()->json('data.blocks');
        $this->assertNotContains('contracts_current', array_column($limited, 'key'));
        $this->getJson($api.'/history/'.$id)->assertForbidden();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('procurement_contracts', 4);
    }

    private function contract(Organization $organization, string $title, string $currency, int $value, string $status, string $end): int
    {
        $supplier = (int) $this->postJson('/api/parties', [
            'type' => 'company', 'company_name' => $title.' supplier', 'roles' => ['supplier'],
        ])->assertCreated()->json('data.id');

        return DB::table('procurement_contracts')->insertGetId([
            'organization_id' => $organization->id, 'supplier_id' => $supplier, 'title' => $title, 'number' => $title,
            'currency' => $currency, 'value' => $value, 'status' => $status, 'notice_days' => 10,
            'starts_on' => today()->subDays(10)->toDateString(), 'ends_on' => $end,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_actual_cash_evidence_has_separate_currencies_and_requires_source_permissions_on_saved_reviews(): void
    {
        [$owner, $organization] = $this->workspace('owner', 'Cash evidence workspace');
        $foreign = Organization::create(['name' => 'Foreign cash workspace']);
        $this->cashVoucher($foreign, 'FOREIGN-CASH', 9876);
        $this->cashVoucher($organization, 'PRIVATE-CASH', 100);
        $this->cashVoucher($organization, 'PRIVATE-PREVIOUS', 12, ['movement_date' => '2026-01-28']);
        $this->cashVoucher($organization, 'PRIVATE-USD', 40, ['currency' => 'USD', 'category' => 'loan']);
        $this->cashVoucher($organization, 'PRIVATE-RENT', 200, ['direction' => 'outgoing', 'category' => 'rent']);
        $this->cashVoucher($organization, 'PRIVATE-PENDING', 70, ['method' => 'check', 'check_status' => 'pending']);
        $settled = $this->cashVoucher($organization, 'PRIVATE-CLEARED', 60, ['method' => 'check', 'check_status' => 'cleared', 'movement_date' => '2026-01-31']);
        DB::table('cash_settlement_confirmations')->insert([
            'organization_id' => $organization->id, 'cash_movement_id' => $settled,
            'destination' => 'bank', 'settled_on' => '2026-02-28', 'created_by' => $owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('bank_statement_lines')->insert([
            'organization_id' => $organization->id, 'transaction_date' => '2026-02-28', 'description' => 'PRIVATE-BANK-DESCRIPTION',
            'amount' => 60, 'currency' => 'ILS', 'matched_cash_movement_id' => $settled, 'status' => 'matched',
            'imported_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $author = User::factory()->create();
        $organization->users()->attach($author->id, ['role' => 'admin']);
        $this->actingInWorkspace($author, $organization);
        $api = '/api/ai/business-advisor';
        $period = ['from' => '2026-02-01', 'to' => '2026-02-28', 'focus' => 'cash', 'language' => 'en'];
        Http::preventStrayRequests();
        $evidence = $this->getJson($api.'?'.http_build_query($period))->assertOk()->json('data');
        $block = collect($evidence['blocks'])->firstWhere('key', 'actual_cash_flow');
        $this->assertSame('/app/reports/actual-cash-flow', $block['source']);
        $metrics = collect($block['metrics'])->keyBy(fn ($m) => $m['key'].'|'.$m['unit']);
        $this->assertEquals(160, $metrics['actual_cash_incoming|ILS']['current']);
        $this->assertEquals(200, $metrics['actual_cash_outgoing|ILS']['current']);
        $this->assertEquals(-40, $metrics['actual_cash_net|ILS']['current']);
        $this->assertEquals(12, $metrics['actual_cash_net|ILS']['previous']);
        $this->assertEquals(40, $metrics['actual_cash_financing_net|USD']['current']);
        $this->assertEquals(70, $metrics['actual_cash_excluded_incoming|ILS']['current']);
        $this->assertEquals(1, $metrics['actual_cash_excluded_count|ILS vouchers']['current']);
        $this->assertTrue(collect($evidence['signals'])->contains('type', 'actual_cash_outflow'));
        $this->assertTrue(collect($evidence['signals'])->contains('type', 'actual_cash_excluded'));
        Http::assertNothingSent();
        $this->configureProvider();
        Http::fake(['https://ai.example.test/*' => Http::response([
            'model' => 'advisor-test-model',
            'choices' => [['message' => ['content' => 'Review cash evidence.']]],
            'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 12, 'total_tokens' => 52],
        ])]);
        $id = (int) $this->postJson($api, $period + ['save_review' => true])->assertOk()->json('data.review_id');
        $this->assertGreaterThan(0, $id);
        $this->getJson($api.'/history/'.$id)->assertOk();
        Http::assertSent(function ($request): bool {
            $body = json_encode($request['messages'], JSON_THROW_ON_ERROR);

            return str_contains($body, 'actual_cash_flow') && ! str_contains($body, 'PRIVATE-')
                && ! str_contains($body, 'FOREIGN-CASH') && ! str_contains($body, '9876');
        });
        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'Cash but no actual-cash-flow report', 'base_role' => 'employee', 'is_custom' => true,
            'permissions' => json_encode(['ai.assistant.use', 'ai.business_data.use', 'ai.business_advisor.history', 'reports.view', 'finance.cash.view', 'finance.sales.view', 'finance.purchases.view'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('memberships')->where('organization_id', $organization->id)->where('user_id', $author->id)
            ->update(['role' => 'employee', 'workspace_role_id' => $role]);
        WorkspacePermissions::flushCustomCache();
        $this->actingInWorkspace($author, $organization);
        $data = $this->getJson($api.'?'.http_build_query($period))->assertOk()->json('data');
        $this->assertFalse(collect($data['blocks'])->contains('key', 'actual_cash_flow'));
        $this->getJson($api.'/history/'.$id)->assertForbidden();
        Http::assertSentCount(1);
    }

    private function cashVoucher(Organization $organization, string $number, int $amount, array $overrides = []): int
    {
        return DB::table('cash_movements')->insertGetId([
            'organization_id' => $organization->id, 'number' => $number, 'amount' => $amount,
            'currency' => 'ILS', 'direction' => 'incoming', 'category' => 'customer_receipt', 'method' => 'cash',
            'status' => 'posted', 'movement_date' => '2026-02-28', 'branch_label' => 'PRIVATE-BRANCH',
            'created_at' => now(), 'updated_at' => now(), ...$overrides,
        ]);
    }

    private function order(Organization $organization, string $number, int $price, string $currency): void
    {
        $party = (int) $this->postJson('/api/parties', [
            'type' => 'company', 'company_name' => 'Confidential order customer', 'roles' => ['customer'],
        ])->assertCreated()->json('data.id');
        $id = DB::table('trade_documents')->insertGetId([
            'organization_id' => $organization->id, 'party_id' => $party,
            'kind' => 'sales_order', 'number' => $number, 'status' => 'partial_invoiced',
            'issue_date' => today()->toDateString(), 'expected_on' => today()->subDay()->toDateString(),
            'currency' => $currency, 'total' => 10 * $price, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trade_document_lines')->insert([
            'organization_id' => $organization->id, 'trade_document_id' => $id,
            'description' => 'Synthetic item', 'quantity' => 10, 'unit_price' => $price,
            'fulfilled_quantity' => 5, 'invoiced_quantity' => 2, 'affects_inventory' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function invoice(string $price): void
    {
        $partyId = (int) $this->postJson('/api/parties', [
            'type' => 'company', 'company_name' => 'Confidential customer name', 'roles' => ['customer'],
        ])->assertCreated()->json('data.id');
        $documentId = (int) $this->postJson('/api/finance/documents', [
            'kind' => 'sale_invoice',
            'party_id' => $partyId,
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(10)->toDateString(),
            'currency' => 'ILS',
            'lines' => [[
                'description' => 'Test service', 'quantity' => '1',
                'unit_price' => $price, 'tax_rate' => '0', 'affects_inventory' => false,
            ]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/finance/documents/{$documentId}/issue", ['acknowledge_warnings' => false])->assertOk();
    }

    private function configureProvider(): void
    {
        config([
            'ai.enabled' => true,
            'ai.default_provider' => 'openai',
            'ai.fallback_providers' => [],
            'ai.providers' => [
                'openai' => [
                    'driver' => 'openai_compatible',
                    'label' => 'OpenAI',
                    'base_url' => 'https://ai.example.test',
                    'chat_path' => '/v1/chat/completions',
                    'model' => 'advisor-test-model',
                    'max_tokens_field' => 'max_tokens',
                    'max_output_tokens' => 1800,
                    'auth' => ['mode' => 'api_key', 'api_key' => 'server-only-key'],
                ],
            ],
        ]);
    }

    private function workspace(string $role, string $name): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => $name]);
        $organization->users()->attach($user->id, ['role' => $role]);

        return [$user, $organization];
    }

    private function actingInWorkspace(User $user, Organization $organization): void
    {
        $this->actingAs($user)->withSession([
            OrganizationAccess::SESSION_KEY => $organization->id,
        ]);
    }
}
