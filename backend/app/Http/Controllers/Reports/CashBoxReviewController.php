<?php

namespace App\Http\Controllers\Reports;

use App\Exceptions\SafeValidationException;
use App\Http\Controllers\Controller;
use App\Models\CashMovement;
use App\Models\Party;
use App\Models\PartyAdjustment;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Governance\ApprovalWorkflowService;
use App\Services\Parties\PartyAdjustmentService;
use App\Services\Reports\CashBoxLedger;
use App\Services\Reports\CashBoxReportService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashBoxReviewController extends Controller
{
    use ResolvesReportRange;

    public function index(Request $request, CashBoxReportService $cash): JsonResponse
    {
        $this->authorizeReports($request);
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());
        abort_if($to->gt(CarbonImmutable::today()), 422);
        $summary = $cash->forRange($from, $to);
        $organization = app(TenantContext::class)->id();
        $currency = $summary['currency'];
        $start = $summary['opening_date'] && $summary['opening_date'] > $summary['from']
            ? $summary['opening_date'] : $summary['from'];

        $ledger = app(CashBoxLedger::class)->query((int) $organization, $currency, $start, $summary['to']);

        $statement = $ledger
            ->select('movements.*')
            ->selectRaw('round(? + sum(incoming - outgoing) over (order by movement_day, source, id rows unbounded preceding), 2) as running_balance', [$summary['opening'] + $summary['opening_in_period']]);
        $query = DB::query()->fromSub($statement, 'statement');
        $filters = $request->validate([
            'category' => ['nullable', 'string', 'max:48'],
            'method' => ['nullable', 'string', 'max:40'],
            'side' => ['nullable', 'in:incoming,outgoing'],
        ]);
        $rows = $query->when($filters['category'] ?? null, fn ($q, $category) => $q->where('category', $category))
            ->when($filters['method'] ?? null, fn ($q, $method) => $q->where('method', $method))
            ->when($filters['side'] ?? null, fn ($q, $side) => $q->where($side, '>', 0))
            ->orderBy('movement_day')->orderBy('source')->orderBy('id')->paginate(50);

        $adjustments = DB::table('party_adjustments as a')
            ->join('parties as p', fn ($join) => $join->on('p.id', '=', 'a.party_id')->on('p.organization_id', '=', 'a.organization_id'))
            ->where('a.organization_id', $organization)
            ->where('a.currency', $currency)
            ->where('a.status', 'posted')
            ->whereDate('a.adjustment_date', '>=', $summary['from'])
            ->whereDate('a.adjustment_date', '<=', $summary['to'])
            ->selectRaw("a.id, a.party_id, a.number, a.side, a.direction, a.amount, date(a.adjustment_date) as adjustment_date, a.reason, a.notes, a.offset_group, a.financial_document_id, coalesce(nullif(p.company_name, ''), p.name) as party_name");
        $candidates = (clone $adjustments)->whereNull('a.offset_group')->whereNull('a.financial_document_id');
        $possibleIncoming = (float) (clone $candidates)->where('a.side', 'customer')->where('a.direction', 'we_owe')->sum('a.amount');
        $possibleOutgoing = (float) (clone $candidates)->where('a.side', 'supplier')->where('a.direction', 'owed_to_us')->sum('a.amount');
        $review = $adjustments->orderByDesc('a.adjustment_date')->orderByDesc('a.id')->paginate(50, ['*'], 'adjustment_page');

        return response()->json(['data' => [
            'statement' => $rows,
            'adjustments' => $review,
            'possible_incoming' => round($possibleIncoming, 2),
            'possible_outgoing' => round($possibleOutgoing, 2),
            'can_receive' => FinanceAuthorization::allows($request->user(), 'finance.cash.receive') && FinanceAuthorization::allows($request->user(), 'finance.sales.manage'),
            'can_pay' => FinanceAuthorization::allows($request->user(), 'finance.cash.pay') && FinanceAuthorization::allows($request->user(), 'finance.purchases.manage'),
        ]]);
    }

    public function convert(Request $request, int $adjustment, PartyAdjustmentService $adjustments, CashMovementService $cash, AccountingPeriodService $periods, ApprovalWorkflowService $approvals): JsonResponse
    {
        $this->authorizeReports($request);
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        $data = $request->validate([
            'method' => ['required', 'in:cash,bank_transfer'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'confirmed' => ['required', 'accepted'],
            'acknowledge_similar' => ['sometimes', 'accepted'],
        ]);
        $movement = DB::transaction(fn () => $this->convertEntry($request, $adjustment, $data, $adjustments, $cash, $periods, $approvals), 3);

        return response()->json(['data' => ['id' => $movement->id, 'number' => $movement->number]]);
    }

    public function convertBatch(Request $request, PartyAdjustmentService $adjustments, CashMovementService $cash, AccountingPeriodService $periods, ApprovalWorkflowService $approvals): JsonResponse
    {
        $this->authorizeReports($request);
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        $data = $request->validate([
            'method' => ['required', 'in:cash,bank_transfer'],
            'confirmed' => ['required', 'accepted'],
            'entries' => ['required', 'array', 'min:1', 'max:100'],
            'entries.*.id' => ['required', 'integer', 'distinct'],
            'entries.*.amount' => ['required', 'numeric', 'gt:0'],
            'entries.*.date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $converted = DB::transaction(function () use ($request, $data, $adjustments, $cash, $periods, $approvals): array {
            $results = [];
            $entries = collect($data['entries'])->sortBy('id');
            foreach ($entries as $entry) {
                $movement = $this->convertEntry($request, (int) $entry['id'], [...$entry, 'method' => $data['method']], $adjustments, $cash, $periods, $approvals);
                $results[] = ['adjustment_id' => (int) $entry['id'], 'id' => $movement->id, 'number' => $movement->number];
            }

            return $results;
        }, 3);

        return response()->json(['data' => ['count' => count($converted), 'movements' => $converted]]);
    }

    private function convertEntry(Request $request, int $adjustment, array $data, PartyAdjustmentService $adjustments, CashMovementService $cash, AccountingPeriodService $periods, ApprovalWorkflowService $approvals): CashMovement
    {
        $actor = (int) $request->user()->id;
        $entry = PartyAdjustment::query()->lockForUpdate()->findOrFail($adjustment);
        $party = Party::query()->findOrFail($entry->party_id);
        abort_unless($request->user()->can('view', $party), 403);
        $incoming = $entry->side === 'customer' && $entry->direction === 'we_owe';
        $outgoing = $entry->side === 'supplier' && $entry->direction === 'owed_to_us';
        if ($entry->status !== PartyAdjustment::STATUS_POSTED || $entry->offset_group || $entry->financial_document_id || ($incoming === false && $outgoing === false)) {
            throw SafeValidationException::forField('adjustment', 'cash_review_not_convertible');
        }

        FinanceAuthorization::authorize($request->user(), $incoming ? 'finance.sales.manage' : 'finance.purchases.manage');
        FinanceAuthorization::authorize($request->user(), $incoming ? 'finance.cash.receive' : 'finance.cash.pay');
        $date = $entry->adjustment_date->toDateString();
        if (abs((float) $entry->amount - (float) $data['amount']) > 0.00005 || $date !== $data['date']) {
            throw SafeValidationException::forField('adjustment', 'cash_review_changed');
        }

        if ($periods->isClosed($date)) {
            throw SafeValidationException::forField('period', 'cash_review_period_closed', ['month' => substr($date, 0, 7)]);
        }

        $periods->assertOpen($date);
        $direction = $incoming ? 'incoming' : 'outgoing';
        DB::table('organizations')->where('id', app(TenantContext::class)->id())->lockForUpdate()->first();
        $similar = CashMovement::query()->where('party_id', $entry->party_id)
            ->where('currency', $entry->currency)->where('direction', $direction)
            ->whereIn('status', ['draft', 'posted'])->whereNull('reversal_of_id')
            ->whereDate('movement_date', '>=', $entry->adjustment_date->copy()->subDays(3)->toDateString())
            ->whereDate('movement_date', '<=', $entry->adjustment_date->copy()->addDays(3)->toDateString())
            ->whereRaw('abs(amount - ?) <= 0.0001', [(float) $entry->amount])
            ->orderBy('movement_date')->orderBy('id')->get(['number', 'movement_date', 'status', 'method']);
        $acknowledged = (bool) ($data['acknowledge_similar'] ?? false);
        if ($similar->isNotEmpty() && $acknowledged === false) {
            $references = $similar->take(5)->map(fn (CashMovement $movement): string => sprintf(
                '%s (%s, %s, %s)',
                $movement->number,
                $movement->movement_date->toDateString(),
                __('feedback.cash_review_method_'.$movement->method),
                __('feedback.cash_review_status_'.$movement->status),
            ))->implode(' / ');
            throw SafeValidationException::forField('adjustment', 'cash_review_similar_payment', ['number' => $entry->number, 'count' => $similar->count(), 'references' => $references]);
        }

        $reference = 'Converted '.$entry->number;
        $adjustments->void($entry, $reference, $actor);
        $draft = $cash->createDraft([
            'party_id' => $entry->party_id,
            'direction' => $direction,
            'category' => $incoming ? 'customer_receipt' : 'supplier_payment',
            'amount' => $entry->amount,
            'currency' => $entry->currency,
            'movement_date' => $date,
            'method' => $data['method'],
            'reference' => $reference,
            'notes' => trim($reference.' | '.$entry->reason.' | '.$entry->notes),
            'allocations' => [],
        ], $actor);
        if ($outgoing) {
            $approvals->assertPaymentApproved($draft, $actor);
        }

        return $cash->post($draft, $actor);
    }
}
