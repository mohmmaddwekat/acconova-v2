<?php

namespace App\Actions\AI;

use App\Exceptions\AiRequestFailed;
use App\Models\AiConversation;
use App\Models\AiImportDraft;
use App\Models\AiMessage;
use App\Models\User;
use App\Queries\AI\AiConversationQuery;
use App\Services\AI\AiAssistantOrchestrator;
use App\Services\AI\AiConversationMemory;
use App\Services\AI\AiGateway;
use App\Services\AI\AiImageAnalyzer;
use App\Services\AI\AiMessageContextBuilder;
use App\Services\AI\AiScreenContextCache;
use App\Services\AI\AiWorkRunner;
use App\Services\AI\Import\ImportFileRowExtractor;
use App\Services\AI\Import\ScannedPdfException;
use App\Services\Billing\AiCreditService;
use App\Tenancy\TenantContext;
use Throwable;

class SendAiMessage
{
    public function __construct(
        private AiGateway $gateway,
        private AiConversationMemory $memory,
        private AiAssistantOrchestrator $orchestrator,
        private AiWorkRunner $workRunner,
        private AiImageAnalyzer $imageAnalyzer,
        private AiCreditService $credits,
        private ImportFileRowExtractor $importExtractor,
        private AiScreenContextCache $screenContext,
        private AiMessageContextBuilder $contextBuilder,
        private AiConversationQuery $conversations,
    ) {}

    /**
     * Store the user's message (with any image observation, import draft and
     * page context), ask the engine for a reply, bill the usage and return the
     * payload for the response's `data` key.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function execute(User $user, AiConversation $conversation, array $validated): array
    {
        $organization = app(TenantContext::class)->organization();

        if (! $this->credits->ensureAvailable($organization)) {
            throw AiRequestFailed::creditsRequired('Your included AccoNova AI allowance is exhausted. Add AI credits to continue.');
        }

        $messageText = trim((string) ($validated['message'] ?? ''));
        $image = $validated['image'] ?? null;
        $imageReused = false;
        $imageResult = null;

        if (is_array($image) && ! empty($image['data_url'])) {
            [$imageResult, $imageReused] = $this->observeImage($conversation, $image, $messageText);
            $this->bill((int) ($imageResult['total_tokens'] ?? 0));
        }

        $importFile = $validated['import_file'] ?? null;
        $importDraft = null;

        if (is_array($importFile) && ! empty($importFile['data_url'])) {
            $importDraft = $this->createImportDraft($user, $conversation, $importFile);
        }

        if ($messageText === '') {
            $messageText = $importDraft !== null
                ? 'Preview the attached file for import.'
                : 'Analyze the attached image.';
        }

        $userMessage = $this->storeUserMessage(
            $user, $conversation, $messageText, $image, $imageResult, $importDraft, $validated['page_context'] ?? null,
        );

        $result = $this->runEngine($user, $conversation, $userMessage);

        $this->bill((int) $result['total_tokens']);

        $assistantMessage = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'user_id' => null,
            'role' => 'assistant',
            'content' => $result['content'],
            'provider' => $result['provider'],
            'model' => $result['model'],
            'input_tokens' => $result['input_tokens'],
            'output_tokens' => $result['output_tokens'],
            'total_tokens' => $result['total_tokens'],
        ]);

        $conversation->forceFill(['last_message_at' => now()])->save();

        rescue(
            fn () => $this->memory->compactIfNeeded($conversation->fresh(), $this->gateway),
            report: true,
        );

        return [
            'message' => $assistantMessage,
            'usage' => [
                'input_tokens' => $result['input_tokens'],
                'output_tokens' => $result['output_tokens'],
                'total_tokens' => $result['total_tokens'],
                'image_analysis_tokens' => (int) ($imageResult['total_tokens'] ?? 0),
                'image_analyzed_once' => is_array($imageResult),
                'image_reused' => $imageReused,
                'tool_calls' => $result['tool_calls'] ?? [],
            ],
            'tasks' => $this->conversations->tasksShownWith($conversation),
        ];
    }

    /**
     * Reuse an earlier observation of the same image, or analyze it once.
     *
     * @param  array<string, mixed>  $image
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function observeImage(AiConversation $conversation, array $image, string $question): array
    {
        try {
            $imageHash = $this->imageAnalyzer->fingerprint($image);
            $cachedAnalysis = $this->contextBuilder->cachedImageAnalysis($conversation, $imageHash);

            if ($cachedAnalysis !== null) {
                return [[
                    'content' => $cachedAnalysis,
                    'provider' => 'cached',
                    'model' => 'cached',
                    'input_tokens' => 0,
                    'output_tokens' => 0,
                    'total_tokens' => 0,
                    'image_hash' => $imageHash,
                ], true];
            }

            return [$this->imageAnalyzer->analyze($image, $question), false];
        } catch (Throwable $exception) {
            report($exception);

            throw new AiRequestFailed('The attached image could not be analyzed.', 502, 'AI_IMAGE_UNAVAILABLE');
        }
    }

    /**
     * @param  array<string, mixed>  $importFile
     */
    private function createImportDraft(User $user, AiConversation $conversation, array $importFile): AiImportDraft
    {
        try {
            [$rows, $sourceFileType, $importUsage] = $this->importExtractor->extract($importFile);
        } catch (ScannedPdfException $exception) {
            report($exception);

            // Safe to expose verbatim: this exception's message is always the
            // fixed, app-authored string from `PdfRowExtractor`, never a
            // wrapped third-party exception's internals.
            throw new AiRequestFailed($exception->getMessage(), 502, 'AI_IMPORT_FILE_UNAVAILABLE');
        } catch (Throwable $exception) {
            report($exception);

            throw new AiRequestFailed('The attached file could not be processed for import.', 502, 'AI_IMPORT_FILE_UNAVAILABLE');
        }

        $draft = AiImportDraft::create([
            'ai_conversation_id' => $conversation->id,
            'user_id' => $user->id,
            'source_file_name' => (string) ($importFile['name'] ?? 'import'),
            'source_file_type' => $sourceFileType,
            'extracted_rows' => $rows->all(),
            'status' => AiImportDraft::STATUS_DRAFT,
        ]);

        $this->bill((int) ($importUsage['total_tokens'] ?? 0));

        return $draft;
    }

    /**
     * @param  array<string, mixed>|null  $image
     * @param  array<string, mixed>|null  $imageResult
     * @param  array<string, mixed>|null  $pageContext
     */
    private function storeUserMessage(
        User $user,
        AiConversation $conversation,
        string $messageText,
        ?array $image,
        ?array $imageResult,
        ?AiImportDraft $importDraft,
        ?array $pageContext,
    ): AiMessage {
        $content = $messageText;

        if (is_array($imageResult)) {
            $content .= $this->contextBuilder->imageContext(
                (string) ($image['name'] ?? 'image'),
                (string) ($imageResult['content'] ?? ''),
                (string) ($imageResult['image_hash'] ?? ''),
            );
        }

        if ($importDraft !== null) {
            $content .= $this->contextBuilder->importContext($importDraft);
        }

        if (is_array($pageContext)) {
            $content .= $this->screenContext->block($conversation, $pageContext);
        }

        $userMessage = AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'user_id' => $user->id,
            'role' => 'user',
            'content' => $content,
        ]);

        $conversation->forceFill([
            'title' => $conversation->title ?: mb_substr($messageText, 0, 80),
            'last_message_at' => now(),
        ])->save();

        return $userMessage;
    }

    /**
     * @return array<string, mixed>
     */
    private function runEngine(User $user, AiConversation $conversation, AiMessage $userMessage): array
    {
        $context = $this->memory->context($conversation);

        try {
            $engine = $conversation->mode === 'work' ? $this->workRunner : $this->orchestrator;

            return $engine->chat($conversation, $user, $context, null);
        } catch (Throwable $exception) {
            report($exception);

            throw new AiRequestFailed(
                'The AI service is temporarily unavailable.',
                $this->gateway->configured() ? 502 : 503,
                'AI_UNAVAILABLE',
                ['user_message_id' => $userMessage->id],
            );
        }
    }

    private function bill(int $tokens): void
    {
        if ($tokens <= 0) {
            return;
        }

        rescue(
            fn () => $this->credits->consumeOverage(app(TenantContext::class)->organization(), $tokens),
            report: true,
        );
    }
}
