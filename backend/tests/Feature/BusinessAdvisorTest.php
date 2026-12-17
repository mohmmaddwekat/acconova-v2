<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->invoice('986543.21');

        [$owner, $organization] = $this->workspace('owner', 'My workspace');
        $this->actingInWorkspace($owner, $organization);
        $this->invoice('1234.56');
        $period = ['from' => today()->subDays(2)->toDateString(), 'to' => today()->toDateString(), 'focus' => 'sales'];

        Http::preventStrayRequests();
        $this->getJson('/api/ai/business-advisor?'.http_build_query($period))
            ->assertOk()
            ->assertJsonPath('data.blocks.0.key', 'sales')
            ->assertJsonPath('data.blocks.0.metrics.0.current', 1)
            ->assertJsonPath('data.blocks.0.metrics.1.current', 1234.56)
            ->assertJsonPath('data.blocks.0.metrics.1.previous', 0)
            ->assertJsonPath('data.previous_to', today()->subDays(3)->toDateString())
            ->assertJsonCount(2, 'data.blocks');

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
            ->assertJsonPath('data.evidence.blocks.0.metrics.1.current', 1234.56);

        Http::assertSentCount(1);
        Http::assertSent(function ($request): bool {
            $body = json_encode($request['messages'], JSON_THROW_ON_ERROR);

            return str_contains($body, '1234.56')
                && ! str_contains($body, '986543.21')
                && ! str_contains($body, 'Confidential customer name')
                && str_contains($body, 'read-only business advisor');
        });
        $this->assertDatabaseCount('financial_documents', 2);
        $this->assertDatabaseHas('ai_messages', ['organization_id' => $organization->id, 'role' => 'assistant', 'total_tokens' => 52]);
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
            $response->assertJsonCount(0, 'data.blocks');
        } else {
            $response->assertForbidden();
        }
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
