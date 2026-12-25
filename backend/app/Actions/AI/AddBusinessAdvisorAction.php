<?php

namespace App\Actions\AI;

use App\Models\User;
use App\Queries\AI\BusinessAdvisorReviewQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AddBusinessAdvisorAction
{
    public function __construct(
        private BusinessAdvisorReviewQuery $reviews,
        private SaveBusinessAdvisorActions $save,
    ) {}

    /**
     * Append a planned action to a saved review (at most 50 per review).
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public function execute(User $user, int $review, array $data): array
    {
        return DB::transaction(function () use ($user, $review, $data): array {
            [$row, $payload] = $this->reviews->open($user, $review, lock: true);

            $actions = $payload['actions'] ?? [];

            if (count($actions) >= 50) {
                throw ValidationException::withMessages(['title' => 'This review already has 50 actions.']);
            }

            $actions[] = [
                'id' => (string) Str::uuid(), ...$data, 'status' => 'planned',
                'progress_note' => null, 'created_at' => now()->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
            ];

            $this->save->execute($user, $row, $payload, $actions, 'action_added');

            return $actions;
        });
    }
}
