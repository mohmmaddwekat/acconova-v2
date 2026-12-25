<?php

namespace Tests\Feature\AI;

use App\Models\BillingAccount;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pins the error and image paths of AiAssistantController::message so the
 * controller can be split without changing what clients receive.
 */
class AiAssistantMessageFlowTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAHnOcQAAAAABJRU5ErkJggg==';

    public function test_exhausted_allowance_returns_a_payment_required_error_before_calling_the_model(): void
    {
        [$user, $organization] = $this->workspace();
        $this->configureProvider();
        config([
            'billing.plans.starter.limits.ai_tokens' => 100,
        ]);
        BillingAccount::create([
            'organization_id' => $organization->id,
            'provider_customer_id' => 'cus_exhausted',
            'provider_subscription_id' => 'sub_exhausted',
            'plan_key' => 'starter',
            'billing_interval' => 'month',
            'status' => 'active',
        ]);
        $conversation = $this->conversation($organization, $user);
        DB::table('ai_messages')->insert([
            'organization_id' => $organization->id,
            'ai_conversation_id' => $conversation,
            'user_id' => null,
            'role' => 'assistant',
            'content' => 'Earlier usage',
            'total_tokens' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::preventStrayRequests();

        $this->postJson("/api/ai/conversations/{$conversation}/messages", ['message' => 'hello'])
            ->assertStatus(402)
            ->assertJsonPath('code', 'AI_CREDITS_REQUIRED')
            ->assertJsonPath('billing_url', '/app/billing')
            ->assertJsonStructure(['message']);

        $this->assertDatabaseMissing('ai_messages', ['role' => 'user', 'content' => 'hello']);
    }

    public function test_an_undecodable_image_returns_a_bad_gateway_error_and_stores_nothing(): void
    {
        [$user, $organization] = $this->workspace();
        $this->configureProvider();
        Http::preventStrayRequests();
        $conversation = $this->conversation($organization, $user);

        $this->postJson("/api/ai/conversations/{$conversation}/messages", [
            'message' => 'what is this',
            'image' => ['data_url' => 'data:image/png;base64,AAAA', 'name' => 'broken.png', 'mime' => 'image/png'],
        ])
            ->assertStatus(502)
            ->assertExactJson([
                'message' => 'The attached image could not be analyzed.',
                'code' => 'AI_IMAGE_UNAVAILABLE',
            ]);

        $this->assertDatabaseMissing('ai_messages', ['role' => 'user']);
    }

    public function test_an_image_is_analyzed_once_and_reused_when_sent_again_in_the_same_conversation(): void
    {
        [$user, $organization] = $this->workspace();
        $this->configureProvider();
        Http::fake(['https://ai.example.test/*' => Http::sequence()
            ->push($this->completion('A receipt for 40 USD.', 25))
            ->push($this->completion(json_encode(['calls' => []], JSON_THROW_ON_ERROR), 15))
            ->push($this->completion('It is a receipt.', 30))
            ->push($this->completion(json_encode(['calls' => []], JSON_THROW_ON_ERROR), 15))
            ->push($this->completion('Still a receipt.', 30)),
        ]);
        $conversation = $this->conversation($organization, $user);
        $image = ['data_url' => 'data:image/png;base64,'.self::PNG, 'name' => 'receipt.png', 'mime' => 'image/png'];

        $first = $this->postJson("/api/ai/conversations/{$conversation}/messages", [
            'message' => 'what is this', 'image' => $image,
        ])->assertOk();

        $first->assertJsonPath('data.usage.image_analyzed_once', true)
            ->assertJsonPath('data.usage.image_reused', false)
            ->assertJsonPath('data.usage.image_analysis_tokens', 25)
            ->assertJsonPath('data.message.content', 'It is a receipt.');
        Http::assertSentCount(3);

        $stored = DB::table('ai_messages')->where('role', 'user')->value('content');
        $this->assertStringContainsString('ACCONOVA_IMAGE_ANALYSIS_V1', $stored);
        $this->assertStringContainsString('A receipt for 40 USD.', $stored);

        $this->postJson("/api/ai/conversations/{$conversation}/messages", [
            'message' => 'and now?', 'image' => $image,
        ])
            ->assertOk()
            ->assertJsonPath('data.usage.image_analyzed_once', true)
            ->assertJsonPath('data.usage.image_reused', true)
            ->assertJsonPath('data.usage.image_analysis_tokens', 0);

        Http::assertSentCount(5);
    }

    public function test_a_failing_model_returns_unavailable_and_keeps_the_user_message(): void
    {
        [$user, $organization] = $this->workspace();
        $this->configureProvider();
        Http::fake(['https://ai.example.test/*' => Http::response(['error' => 'boom'], 500)]);
        $conversation = $this->conversation($organization, $user);

        $response = $this->postJson("/api/ai/conversations/{$conversation}/messages", ['message' => 'hello there'])
            ->assertStatus(502)
            ->assertJsonPath('code', 'AI_UNAVAILABLE')
            ->assertJsonPath('message', 'The AI service is temporarily unavailable.');

        $userMessageId = DB::table('ai_messages')->where('role', 'user')->where('content', 'hello there')->value('id');
        $this->assertNotNull($userMessageId);
        $response->assertJsonPath('user_message_id', $userMessageId);
        $this->assertDatabaseMissing('ai_messages', ['role' => 'assistant']);
    }

    /** @return array<string, mixed> */
    private function completion(string $content, int $tokens): array
    {
        return [
            'model' => 'tool-test-model',
            'choices' => [['message' => ['content' => $content]]],
            'usage' => ['prompt_tokens' => $tokens - 5, 'completion_tokens' => 5, 'total_tokens' => $tokens],
        ];
    }

    private function conversation(Organization $organization, User $user): int
    {
        return (int) $this->postJson('/api/ai/conversations', ['title' => 'Flow'])
            ->assertCreated()
            ->json('data.id');
    }

    /** @return array{0: User, 1: Organization} */
    private function workspace(): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'AI message flow']);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        return [$user, $organization];
    }

    private function configureProvider(): void
    {
        config([
            'billing.enabled' => false,
            'ai.enabled' => true,
            'ai.default_provider' => 'openai',
            'ai.fallback_providers' => [],
            'ai.tools.enabled' => true,
            'ai.tools.max_calls' => 4,
            'ai.tools.planner_max_output_tokens' => 450,
            'ai.tools.max_result_chars' => 30000,
            'ai.providers' => [
                'openai' => [
                    'driver' => 'openai_compatible',
                    'label' => 'OpenAI',
                    'base_url' => 'https://ai.example.test',
                    'chat_path' => '/v1/chat/completions',
                    'model' => 'tool-test-model',
                    'max_tokens_field' => 'max_tokens',
                    'max_output_tokens' => 1200,
                    'auth' => ['mode' => 'api_key', 'api_key' => 'server-only-key'],
                ],
            ],
        ]);
    }
}
