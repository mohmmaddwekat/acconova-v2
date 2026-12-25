<?php

namespace App\Actions\AI;

use App\Models\User;
use App\Queries\AI\BusinessAdvisorReviewQuery;
use Illuminate\Support\Facades\Crypt;

class SaveBusinessAdvisorActions
{
    public function __construct(
        private BusinessAdvisorReviewQuery $reviews,
        private AuditBusinessAdvisorReview $audit,
    ) {}

    /**
     * Re-encrypt a review's payload with its new action list and audit it.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<array<string, mixed>>  $actions
     */
    public function execute(User $user, object $row, array $payload, array $actions, string $event): void
    {
        $payload['actions'] = $actions;

        $this->reviews->forUser($user)->where('id', $row->id)->update([
            'encrypted_payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        ]);

        $this->audit->execute($user, (int) $row->id, $event);
    }
}
