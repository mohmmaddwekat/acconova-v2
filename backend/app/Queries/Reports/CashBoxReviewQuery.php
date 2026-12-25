<?php

namespace App\Queries\Reports;

use App\Models\User;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Reports\CashBoxLedger;
use App\Services\Reports\CashBoxReportService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CashBoxReviewQuery
{
    public function __construct(private CashBoxReportService $cash, private CashBoxLedger $ledger, private TenantContext $tenant) {}

    /**
     * The cash-box statement with a running balance, plus posted adjustments that could be turned into cash movements.
     *
     * @param  array<string, mixed>  $filters  category, method and side
     * @return array<string, mixed>
     */
    public function statement(User $user, CarbonImmutable $from, CarbonImmutable $to, array $filters): array
    {
        abort_if($to->gt(CarbonImmutable::today()), 422);
        $summary = $this->cash->forRange($from, $to);
        $organization = $this->tenant->id();
        $currency = $summary['currency'];
        $start = $summary['opening_date'] && $summary['opening_date'] > $summary['from']
            ? $summary['opening_date'] : $summary['from'];

        $ledger = $this->ledger->query((int) $organization, $currency, $start, $summary['to']);

        $statement = $ledger
            ->select('movements.*')
            ->selectRaw('round(? + sum(incoming - outgoing) over (order by movement_day, source, id rows unbounded preceding), 2) as running_balance', [$summary['opening'] + $summary['opening_in_period']]);
        $query = DB::query()->fromSub($statement, 'statement');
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

        return [
            'statement' => $rows,
            'adjustments' => $review,
            'possible_incoming' => round($possibleIncoming, 2),
            'possible_outgoing' => round($possibleOutgoing, 2),
            'can_receive' => FinanceAuthorization::allows($user, 'finance.cash.receive') && FinanceAuthorization::allows($user, 'finance.sales.manage'),
            'can_pay' => FinanceAuthorization::allows($user, 'finance.cash.pay') && FinanceAuthorization::allows($user, 'finance.purchases.manage'),
        ];
    }
}
