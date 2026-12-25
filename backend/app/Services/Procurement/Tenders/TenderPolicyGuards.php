<?php

namespace App\Services\Procurement\Tenders;

use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tender policy settings, approvals and publish/award validation.
 */
class TenderPolicyGuards
{
    public function lockPolicy(): void
    {
        DB::table('organizations')->where('id', $this->organizationId())->lockForUpdate()->first();
    }

    public function policySettings(): array
    {
        $row = DB::table('procurement_tender_policies')->where('organization_id', $this->organizationId())->first();

        return ['publish_required' => (bool) ($row?->publish_required ?? false), 'award_required' => (bool) ($row?->award_required ?? false)];
    }

    public function approvals(): Builder
    {
        return DB::table('procurement_tender_approvals')->where('organization_id', $this->organizationId());
    }

    public function invalidateApproval(object $row): void
    {
        $this->approvals()->where('tender_id', $row->id)->where('status', 'pending')
            ->update(['status' => 'superseded', 'updated_at' => now()]);
    }

    public function requestApproval(Request $request, object $row, string $action, string $reason, ?int $invitation = null): JsonResponse
    {
        abort_if($this->approvals()->where('tender_id', $row->id)->where('status', 'pending')->exists(), 422, 'A request is already pending.');
        $id = $this->approvals()->insertGetId([
            'organization_id' => $this->organizationId(), 'tender_id' => $row->id,
            'action' => $action, 'invitation_id' => $invitation, 'requested_by' => $request->user()->id,
            'request_reason' => $reason, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['data' => ['id' => $id, 'status' => $row->status], 'approval_pending' => true], 202);
    }

    public function validatePublish(object $row): void
    {
        abort_unless($row->status === 'draft' && $row->deadline >= today()->toDateString(), 422);
        abort_unless(app(TenderOffers::class)->invitations($row)->exists(), 422, 'Invite at least one supplier before publishing.');
        if ($row->requisition_id) {
            abort_unless(DB::table('purchase_requisitions')->where('organization_id', $row->organization_id)
                ->where('id', $row->requisition_id)->lockForUpdate()->first()?->status === 'approved', 422, 'Source requisition is no longer approved.');
        }
    }

    public function validateAward(object $row, int $invitation): object
    {
        abort_unless($row->status === 'closed' && $row->type !== 'rfi', 422);
        $winner = app(TenderOffers::class)->invitations($row)->where('id', $invitation)->whereNotNull('submitted_at')->whereNotNull('scores')->first();
        abort_unless($winner, 422, 'Evaluate the submitted offer before awarding.');
        abort_if(app(TenderOffers::class)->invitations($row)->whereNotNull('submitted_at')->whereNull('scores')->exists(), 422, 'Evaluate all submitted offers before awarding.');

        return $winner;
    }

    public function awardWinner(Request $request, object $row, object $winner, string $reason): void
    {
        $this->save($row, ['status' => 'awarded', 'winning_invitation_id' => $winner->id, 'awarded_by' => $request->user()->id, 'award_reason' => $reason]);
    }

    public function organizationId(): int
    {
        return app(TenantContext::class)->id();
    }

    public function save(object $tender, array $data): void
    {
        DB::table('procurement_tenders')->where('organization_id', $tender->organization_id)->where('id', $tender->id)
            ->update([...$data, 'updated_at' => now()]);
    }
}
