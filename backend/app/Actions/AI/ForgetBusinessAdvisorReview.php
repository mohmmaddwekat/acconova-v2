<?php

namespace App\Actions\AI;

use App\Models\User;
use App\Queries\AI\BusinessAdvisorReviewQuery;
use Illuminate\Support\Facades\DB;

class ForgetBusinessAdvisorReview
{
    public function __construct(
        private BusinessAdvisorReviewQuery $reviews,
        private AuditBusinessAdvisorReview $audit,
    ) {}

    public function execute(User $user, int $review): void
    {
        DB::transaction(function () use ($user, $review): void {
            $row = $this->reviews->forUser($user)->where('id', $review)->lockForUpdate()->first();
            abort_unless($row, 404);

            $this->reviews->forUser($user)->where('id', $review)->delete();
            $this->audit->execute($user, $review, 'deleted');
        });
    }
}
