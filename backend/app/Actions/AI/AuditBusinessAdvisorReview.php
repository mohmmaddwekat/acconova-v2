<?php

namespace App\Actions\AI;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class AuditBusinessAdvisorReview
{
    public function execute(User $user, int $review, string $action): void
    {
        DB::table('business_advisor_review_events')->insert([
            'organization_id' => app(TenantContext::class)->id(),
            'actor_id' => $user->id,
            'review_id' => $review,
            'action' => $action,
            'created_at' => now(),
        ]);
    }
}
