<?php

namespace App\Services\Governance;

use Illuminate\Support\Facades\DB;

/**
 * Workspace notifications that follow an approval decision.
 */
class ApprovalNotifications
{
    /**
     * The reviewer has acted, so their own "approval required" alert is read; once the
     * request is settled nobody else needs it either.
     */
    public function markReviewed(int $organizationId, int $approvalId, int $reviewerId, bool $settled): void
    {
        $read = ['read_at' => now(), 'updated_at' => now()];

        DB::table('workspace_notifications')->where('organization_id', $organizationId)
            ->where('event_key', 'approval-required:'.$approvalId.':'.$reviewerId)
            ->whereNull('read_at')->update($read);

        if ($settled) {
            DB::table('workspace_notifications')->where('organization_id', $organizationId)
                ->where('event_key', 'like', 'approval-required:'.$approvalId.':%')
                ->whereNull('read_at')->update($read);
        }
    }

    /**
     * Tell the requester how their request is progressing.
     */
    public function notifyRequester(int $organizationId, object $approval): void
    {
        DB::table('workspace_notifications')->insertOrIgnore([
            'organization_id' => $organizationId,
            'user_id' => $approval->requested_by,
            'event_key' => 'approval-review-progress:'.$approval->id.':'.$approval->approved_count.':'.$approval->status,
            'kind' => match ($approval->status) {
                'approved' => 'approval_approved',
                'rejected' => 'approval_rejected',
                default => 'approval_progress',
            },
            'category' => 'activity',
            'data' => json_encode([
                'name' => match ($approval->status) {
                    'approved' => 'Approval approved',
                    'rejected' => 'Approval rejected',
                    default => 'Approval progress',
                },
                'detail' => $approval->status === 'pending'
                    ? sprintf('%d of %d required approvals completed.', $approval->approved_count, $approval->required_approvals)
                    : $approval->reason,
            ], JSON_THROW_ON_ERROR),
            'url' => '/app/finance/approvals',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
