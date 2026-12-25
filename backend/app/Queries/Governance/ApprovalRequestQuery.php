<?php

namespace App\Queries\Governance;

use App\Models\User;
use App\Services\Finance\FinanceAuthorization;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Approval requests with who asked, who decided and what each one is about.
 * They have no model, so they are read as plain rows.
 */
class ApprovalRequestQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * The 250 newest requests, with their decisions and a summary of the invoice or payment concerned.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function list(User $user, string $status): Collection
    {
        $query = DB::table('approval_requests as approvals')
            ->leftJoin('users as requester', 'requester.id', '=', 'approvals.requested_by')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'approvals.reviewed_by')
            ->where('approvals.organization_id', $this->tenant->id());

        if ($status !== 'all') {
            $query->where('approvals.status', $status);
        }

        $rows = $query->latest('approvals.id')->limit(250)->get([
            'approvals.id', 'approvals.subject_type', 'approvals.subject_id', 'approvals.category', 'approvals.status',
            'approvals.required_approvals', 'approvals.approved_count', 'approvals.reason', 'approvals.snapshot',
            'approvals.requested_by', 'requester.name as requested_by_name',
            'approvals.reviewed_by', 'reviewer.name as reviewed_by_name', 'approvals.reviewed_at', 'approvals.created_at',
        ]);

        $decisions = $this->decisions($rows->pluck('id')->all());

        return $rows->map(fn ($row): array => [
            ...((array) $row),
            'snapshot' => $row->snapshot ? json_decode($row->snapshot, true) : null,
            'subject' => $this->subject($user, (string) $row->subject_type, (int) $row->subject_id),
            'decisions' => $decisions->get($row->id, collect())->values(),
            'remaining_approvals' => max((int) $row->required_approvals - (int) $row->approved_count, 0),
        ])->values();
    }

    /**
     * @param  list<int>  $approvalIds
     * @return Collection<int, Collection<int, object>>
     */
    private function decisions(array $approvalIds): Collection
    {
        return DB::table('approval_decisions as decision')
            ->join('users as reviewer_user', 'reviewer_user.id', '=', 'decision.reviewer_id')
            ->whereIn('decision.approval_request_id', $approvalIds)
            ->orderBy('decision.id')
            ->get(['decision.id', 'decision.approval_request_id', 'decision.reviewer_id', 'decision.decision', 'decision.decided_at', 'reviewer_user.name as reviewer_name'])
            ->groupBy('approval_request_id');
    }

    /**
     * What the request is about, so the reviewer can see who, how much and when next to the decision.
     * Only shown to those who may see that kind of record.
     *
     * @return array<string, mixed>|null
     */
    private function subject(User $user, string $type, int $id): ?array
    {
        $isReviewer = FinanceAuthorization::allows($user, 'finance.approvals.review');

        if ($type === 'financial_document') {
            return $this->document($user, $id, $isReviewer);
        }

        if ($type === 'cash_movement') {
            return $this->movement($user, $id, $isReviewer);
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function document(User $user, int $id, bool $isReviewer): ?array
    {
        $document = DB::table('financial_documents as d')
            ->leftJoin('parties as p', 'p.id', '=', 'd.party_id')
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.id', $id)
            ->first(['d.number', 'd.kind', 'd.status', 'd.issue_date', 'd.total', 'd.currency', 'p.name as party_name', 'p.company_name as party_company']);

        $canSee = $isReviewer
            || ($document && str_starts_with((string) $document->kind, 'purchase')
                ? FinanceAuthorization::allows($user, 'finance.purchases.view')
                : FinanceAuthorization::allows($user, 'finance.sales.view'));

        return $document && $canSee ? [
            'number' => $document->number,
            'kind' => $document->kind,
            'status' => $document->status,
            'date' => substr((string) $document->issue_date, 0, 10),
            'amount' => $document->total,
            'currency' => $document->currency,
            'party' => $document->party_company ?: $document->party_name,
        ] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function movement(User $user, int $id, bool $isReviewer): ?array
    {
        $movement = DB::table('cash_movements as m')
            ->leftJoin('parties as p', 'p.id', '=', 'm.party_id')
            ->where('m.organization_id', $this->tenant->id())
            ->where('m.id', $id)
            ->first(['m.number', 'm.direction', 'm.status', 'm.movement_date', 'm.amount', 'm.currency', 'm.method', 'm.category', 'p.name as party_name', 'p.company_name as party_company']);

        return $movement && ($isReviewer || FinanceAuthorization::allows($user, 'finance.cash.view')) ? [
            'number' => $movement->number,
            'kind' => $movement->direction === 'incoming' ? 'receipt' : 'payment',
            'status' => $movement->status,
            'date' => substr((string) $movement->movement_date, 0, 10),
            'amount' => $movement->amount,
            'currency' => $movement->currency,
            'method' => $movement->method,
            'party' => $movement->party_company ?: $movement->party_name,
        ] : null;
    }
}
