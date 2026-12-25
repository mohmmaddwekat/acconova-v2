<?php

namespace App\Services\Mcp;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The ready-made prompts offered to MCP clients. A prompt is only offered when its tool is visible to the key.
 */
class McpPromptCatalog
{
    private const PROMPTS = [
        'morning-brief' => [
            'tool' => 'business.morning_brief',
            'description' => 'Summarize what needs attention in the business today.',
            'text' => 'Use business.morning_brief and summarize only the items that need action today. Prioritize cash, overdue customers, stock risks, approvals, and due tasks.',
        ],
        'ceo-snapshot' => [
            'tool' => 'business.ceo_snapshot',
            'description' => 'Create an executive snapshot of the current business.',
            'text' => 'Use business.ceo_snapshot and explain the company position concisely, highlighting material risks, changes, and the next three management actions.',
        ],
        'collections-review' => [
            'tool' => 'collections.queue',
            'description' => 'Review overdue receivables and recommend collection priorities.',
            'text' => 'Use collections.queue, rank overdue customers by balance and age, then recommend the next collection action for each high-priority account.',
        ],
    ];

    /**
     * @param  list<string>  $visibleToolNames
     * @return array{prompts: list<array{name: string, description: string}>}
     */
    public function list(array $visibleToolNames): array
    {
        return ['prompts' => collect(self::PROMPTS)
            ->filter(fn (array $prompt): bool => in_array($prompt['tool'], $visibleToolNames, true))
            ->map(fn (array $prompt, string $name): array => ['name' => $name, 'description' => $prompt['description']])
            ->values()->all()];
    }

    /**
     * @param  list<string>  $visibleToolNames
     * @return array<string, mixed>
     */
    public function get(string $name, array $visibleToolNames): array
    {
        $prompt = self::PROMPTS[$name] ?? throw new HttpException(404, 'Unknown prompt.');

        if (! in_array($prompt['tool'], $visibleToolNames, true)) {
            throw new HttpException(403, 'This MCP token cannot use the requested prompt.');
        }

        return ['description' => $name, 'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $prompt['text']]]]];
    }
}
