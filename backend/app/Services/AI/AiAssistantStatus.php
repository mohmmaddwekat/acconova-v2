<?php

namespace App\Services\AI;

use App\Models\User;

/**
 * What the assistant offers a user right now: whether it is set up, its memory and image limits, and the business tools open to them.
 */
class AiAssistantStatus
{
    public function __construct(
        private AiGateway $gateway,
        private AiBusinessToolRegistry $tools,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        return [
            'configured' => $this->gateway->configured(),
            'memory' => [
                'recent_messages' => (int) config('ai.memory.recent_messages', 20),
                'summarize_after_messages' => (int) config('ai.memory.summarize_after_messages', 40),
            ],
            'vision' => [
                'enabled' => (bool) config('ai-image.enabled', true),
                'max_images_per_message' => 1,
                'max_upload_bytes' => (int) config('ai-image.max_decoded_bytes', 1000000),
                'detail' => (string) config('ai-image.detail', 'low'),
            ],
            'tools' => [
                'enabled' => (bool) config('ai.tools.enabled', true),
                'available' => array_map(
                    fn (array $tool): string => $tool['name'],
                    $this->tools->definitionsFor($user),
                ),
            ],
        ];
    }
}
