<?php

namespace App\Services\Governance;

/**
 * What changed between the stored before and after states of an audited record.
 */
class AuditChangeDiff
{
    /**
     * @return list<array{field: string, before: mixed, after: mixed}>
     */
    public function between(mixed $beforePayload, mixed $afterPayload): array
    {
        $before = $this->decode($beforePayload);
        $after = $this->decode($afterPayload);

        return collect(array_keys($before))->merge(array_keys($after))->unique()->values()
            ->filter(fn (string $key): bool => ($before[$key] ?? null) != ($after[$key] ?? null))
            ->map(fn (string $key): array => [
                'field' => $key,
                'before' => $this->present($before[$key] ?? null),
                'after' => $this->present($after[$key] ?? null),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $payload): array
    {
        if (is_array($payload)) {
            return $payload;
        }

        $decoded = is_string($payload) ? json_decode($payload, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private function present(mixed $value): mixed
    {
        return is_array($value) || is_object($value)
            ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : $value;
    }
}
