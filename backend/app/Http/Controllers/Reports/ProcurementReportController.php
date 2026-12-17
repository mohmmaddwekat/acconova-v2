<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProcurementReportController extends Controller
{
    public function page(Request $request): Response
    {
        $this->authorizeReport($request);

        return Inertia::render('Reports/Procurement');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeReport($request);
        $dates = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = CarbonImmutable::parse($dates['from'])->startOfDay();
        $until = CarbonImmutable::parse($dates['to'])->addDay()->startOfDay();
        $organizationId = app(TenantContext::class)->id();
        $cohort = DB::table('procurement_tenders as tender')
            ->where('tender.organization_id', $organizationId)
            ->where('tender.created_at', '>=', $from)
            ->where('tender.created_at', '<', $until);

        $statuses = (clone $cohort)->selectRaw('tender.status, COUNT(*) as quantity')
            ->groupBy('tender.status')->pluck('quantity', 'status')
            ->map(fn ($value): int => (int) $value)->all();
        $overdue = (clone $cohort)->where('tender.status', 'open')
            ->where('tender.deadline', '<', today()->toDateString())->count();

        $invitationCounts = DB::table('procurement_tender_invitations as invitation')
            ->where('invitation.organization_id', $organizationId)
            ->selectRaw('invitation.tender_id, COUNT(*) as invited, COUNT(invitation.submitted_at) as submitted')
            ->groupBy('invitation.tender_id');
        $published = ['open', 'closed', 'awarded', 'converted'];
        $supplierCohort = (clone $cohort)
            ->whereIn('tender.status', $published)
            ->join('procurement_tender_invitations as invitation', function ($join): void {
                $join->on('invitation.tender_id', '=', 'tender.id')
                    ->on('invitation.organization_id', '=', 'tender.organization_id');
            });
        $participation = (clone $supplierCohort)
            ->selectRaw('COUNT(*) as invited, COUNT(invitation.submitted_at) as submitted')->first();
        $supplierGroups = (clone $supplierCohort)->join('parties as supplier', function ($join): void {
            $join->on('supplier.id', '=', 'invitation.supplier_id')
                ->on('supplier.organization_id', '=', 'invitation.organization_id');
        })
            ->selectRaw('supplier.id, supplier.name, supplier.company_name, COUNT(*) as invited, COUNT(invitation.submitted_at) as submitted')
            ->selectRaw("SUM(CASE WHEN tender.status IN ('awarded', 'converted') AND tender.winning_invitation_id = invitation.id THEN 1 ELSE 0 END) as wins")
            ->groupBy('supplier.id', 'supplier.name', 'supplier.company_name');
        $supplierRows = $supplierGroups->orderByDesc('wins')->orderBy('supplier.id')->limit(501)->get();
        $suppliers = $supplierRows->take(500)->map(fn ($row): array => [
            'id' => $row->id,
            'name' => $row->company_name ?: $row->name,
            'invited' => (int) $row->invited,
            'submitted' => (int) $row->submitted,
            'wins' => (int) $row->wins,
            'response_rate' => $this->percent((int) $row->submitted, (int) $row->invited),
        ])->values();

        $withWinner = $this->withWinner(clone $cohort);
        $currencyTotals = (clone $withWinner)->whereIn('tender.status', ['awarded', 'converted'])
            ->whereNotNull('winning.total')
            ->selectRaw('tender.currency, COUNT(*) as awarded_count, SUM(winning.total) as awarded_value')
            ->selectRaw('SUM(CASE WHEN tender.budget IS NOT NULL THEN tender.budget ELSE 0 END) as known_budget')
            ->selectRaw('SUM(CASE WHEN tender.budget IS NOT NULL THEN winning.total ELSE 0 END) as award_with_budget')
            ->selectRaw('COUNT(tender.budget) as budget_count')
            ->groupBy('tender.currency')->orderBy('tender.currency')->get()
            ->map(fn ($row): array => [
                'currency' => $row->currency,
                'awarded_count' => (int) $row->awarded_count,
                'awarded_value' => (float) $row->awarded_value,
                'budget_count' => (int) $row->budget_count,
                'known_budget' => (float) $row->known_budget,
                'award_with_budget' => (float) $row->award_with_budget,
                'budget_difference' => $row->budget_count > 0 ? round((float) $row->known_budget - (float) $row->award_with_budget, 4) : null,
            ]);

        $rows = $withWinner->leftJoinSub($invitationCounts, 'counts', function ($join): void {
            $join->on('counts.tender_id', '=', 'tender.id');
        })->select('tender.id', 'tender.number', 'tender.title', 'tender.type', 'tender.status',
            'tender.deadline', 'tender.currency', 'tender.budget', 'tender.purchase_order_id',
            'tender.created_at', 'counts.invited', 'counts.submitted')
            ->selectRaw("CASE WHEN tender.status IN ('awarded', 'converted') THEN winning.total ELSE NULL END as awarded_value")
            ->orderByDesc('tender.id')->limit(501)->get();

        return response()->json([
            'data' => [
                'from' => $dates['from'],
                'to' => $dates['to'],
                'as_of' => now()->toDateTimeString(),
                'totals' => [
                    'tenders' => array_sum($statuses),
                    'by_status' => $statuses,
                    'overdue_open' => $overdue,
                    'invited' => (int) $participation->invited,
                    'submitted' => (int) $participation->submitted,
                    'response_rate' => $this->percent((int) $participation->submitted, (int) $participation->invited),
                ],
                'currencies' => $currencyTotals,
                'suppliers' => $suppliers,
                'rows' => $rows->take(500)->map(fn ($row): array => [
                    'id' => $row->id,
                    'number' => $row->number,
                    'title' => $row->title,
                    'type' => $row->type,
                    'status' => $row->status,
                    'deadline' => $row->deadline,
                    'currency' => $row->currency,
                    'budget' => $row->budget === null ? null : (float) $row->budget,
                    'awarded_value' => $row->awarded_value === null ? null : (float) $row->awarded_value,
                    'invited' => (int) ($row->invited ?? 0),
                    'submitted' => (int) ($row->submitted ?? 0),
                    'purchase_order_id' => $row->purchase_order_id,
                    'created_at' => $row->created_at,
                ])->values(),
                'tenders_truncated' => $rows->count() > 500,
                'suppliers_truncated' => $supplierRows->count() > 500,
            ],
        ]);
    }

    private function withWinner(Builder $query): Builder
    {
        return $query->leftJoin('procurement_tender_invitations as winning', function ($join): void {
            $join->on('winning.id', '=', 'tender.winning_invitation_id')
                ->on('winning.tender_id', '=', 'tender.id')
                ->on('winning.organization_id', '=', 'tender.organization_id');
        });
    }

    private function percent(int $numerator, int $denominator): ?float
    {
        return $denominator > 0 ? round(100 * $numerator / $denominator, 2) : null;
    }

    private function authorizeReport(Request $request): void
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'reports.view');
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.tenders.view');
    }
}
