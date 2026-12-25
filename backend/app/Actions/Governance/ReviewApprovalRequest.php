<?php

namespace App\Actions\Governance;

use App\Enums\OrganizationRole;
use App\Models\User;
use App\Services\Governance\ApprovalNotifications;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewApprovalRequest
{
    public function __construct(
        private TenantContext $tenant,
        private ApprovalNotifications $notifications,
    ) {}

    /**
     * Record a reviewer's decision. A rejection settles the request at once; an approval
     * settles it once enough reviewers have approved. A request already settled is returned as it is.
     *
     * @return object the approval request after the decision
     *
     * @throws ValidationException when the requester reviews their own request or reviews twice
     */
    public function execute(User $user, int $approvalId, string $decision): object
    {
        $organizationId = (int) $this->tenant->id();
        $row = DB::table('approval_requests')->where('organization_id', $organizationId)->where('id', $approvalId)->first();
        abort_unless($row, 404);

        if ($row->status !== 'pending') {
            return $row;
        }

        if ((int) $row->requested_by === (int) $user->id && $this->tenant->role() !== OrganizationRole::Owner) {
            throw ValidationException::withMessages([
                'approval' => ['The requester cannot approve their own request. A different authorized reviewer is required.'],
            ]);
        }

        $updated = DB::transaction(fn (): object => $this->decide($organizationId, $row->id, $user->id, $decision), 3);

        $this->notifications->markReviewed($organizationId, $row->id, $user->id, $updated->status !== 'pending');
        $this->notifications->notifyRequester($organizationId, (object) [...(array) $updated, 'reason' => $row->reason, 'requested_by' => $row->requested_by]);

        return $updated;
    }

    private function decide(int $organizationId, int $approvalId, int $reviewerId, string $decision): object
    {
        $locked = DB::table('approval_requests')->where('organization_id', $organizationId)->where('id', $approvalId)->lockForUpdate()->first();
        abort_unless($locked, 404);

        if ($locked->status !== 'pending') {
            return $locked;
        }

        if (DB::table('approval_decisions')->where('approval_request_id', $locked->id)->where('reviewer_id', $reviewerId)->exists()) {
            throw ValidationException::withMessages(['approval' => ['You have already reviewed this approval request.']]);
        }

        DB::table('approval_decisions')->insert([
            'organization_id' => $organizationId,
            'approval_request_id' => $locked->id,
            'reviewer_id' => $reviewerId,
            'decision' => $decision,
            'decided_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $approvedCount = (int) DB::table('approval_decisions')->where('approval_request_id', $locked->id)->where('decision', 'approved')->count();
        $required = max(1, (int) ($locked->required_approvals ?? 1));
        $status = $decision === 'rejected' ? 'rejected' : ($approvedCount >= $required ? 'approved' : 'pending');
        $settled = $status !== 'pending';

        DB::table('approval_requests')->where('id', $locked->id)->update([
            'status' => $status,
            'approved_count' => $approvedCount,
            'reviewed_by' => $settled ? $reviewerId : $locked->reviewed_by,
            'reviewed_at' => $settled ? now() : $locked->reviewed_at,
            'updated_at' => now(),
        ]);

        return DB::table('approval_requests')->where('id', $locked->id)->first();
    }
}
