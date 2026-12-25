<?php

namespace App\Actions\AI;

use App\Models\User;
use App\Queries\AI\BusinessAdvisorReviewQuery;
use Illuminate\Support\Facades\DB;

class UpdateBusinessAdvisorAction
{
    public function __construct(
        private BusinessAdvisorReviewQuery $reviews,
        private SaveBusinessAdvisorActions $save,
    ) {}

    /**
     * Change the status and note of one action inside a saved review.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public function execute(User $user, int $review, string $action, array $data): array
    {
        return DB::transaction(function () use ($user, $review, $action, $data): array {
            [$row, $payload] = $this->reviews->open($user, $review, lock: true);

            $actions = $payload['actions'] ?? [];
            $index = collect($actions)->search(fn (array $item): bool => $item['id'] === $action);
            abort_if($index === false, 404);

            $actions[$index] = [
                ...$actions[$index], 'status' => $data['status'], 'progress_note' => $data['progress_note'] ?? null,
                'updated_at' => now()->toIso8601String(),
            ];

            $this->save->execute($user, $row, $payload, $actions, 'action_updated');

            return $actions;
        });
    }
}
