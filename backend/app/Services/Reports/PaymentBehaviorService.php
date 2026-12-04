<?php

namespace App\Services\Reports;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Who pays on time? For the customers invoiced in a range: how much of it came in, and how many days it took.
 */
class PaymentBehaviorService
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return array{rows: list<array<string, mixed>>, totals: array<string, float|int|null>}
     */
    public function customers(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $organizationId = $this->tenant->id();

        $invoices = DB::table('financial_documents as d')
            ->leftJoin('parties as p', 'p.id', '=', 'd.party_id')
            ->where('d.organization_id', $organizationId)
            ->where('d.kind', 'sale_invoice')
            ->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->whereBetween('d.issue_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("coalesce(d.party_id, 0) as customer_id, max(coalesce(nullif(p.company_name, ''), p.name)) as name, sum(d.total) as invoiced, sum(d.balance_due) as unpaid, count(*) as invoices")
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // Money received against these invoices, with the days it took from the invoice to the payment.
        $payments = DB::table('cash_allocations as a')
            ->join('cash_movements as m', 'm.id', '=', 'a.cash_movement_id')
            ->join('financial_documents as d', 'd.id', '=', 'a.financial_document_id')
            ->where('d.organization_id', $organizationId)
            ->where('d.kind', 'sale_invoice')
            ->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->whereBetween('d.issue_date', [$from->toDateString(), $to->toDateString()])
            ->where('m.direction', 'incoming')
            ->where('m.status', 'posted')
            ->where(function ($query): void {
                $query->whereNull('m.check_status')->orWhereNotIn('m.check_status', ['bounced', 'cancelled']);
            })
            ->get(['d.party_id', 'd.issue_date', 'm.movement_date', 'a.amount']);

        $paid = [];

        foreach ($payments as $payment) {
            $customerId = (int) ($payment->party_id ?? 0);
            $days = max(0, (int) CarbonImmutable::parse(substr((string) $payment->issue_date, 0, 10))->diffInDays(CarbonImmutable::parse(substr((string) $payment->movement_date, 0, 10)), false));
            $amount = (float) $payment->amount;

            $paid[$customerId]['amount'] = ($paid[$customerId]['amount'] ?? 0.0) + $amount;
            $paid[$customerId]['weighted'] = ($paid[$customerId]['weighted'] ?? 0.0) + $amount * $days;
            $paid[$customerId]['within_30'] = ($paid[$customerId]['within_30'] ?? 0.0) + ($days <= 30 ? $amount : 0.0);
        }

        $rows = [];
        $total = ['invoiced' => 0.0, 'paid' => 0.0, 'unpaid' => 0.0, 'weighted' => 0.0];

        foreach ($invoices as $customerId => $invoice) {
            $received = $paid[(int) $customerId]['amount'] ?? 0.0;
            $invoiced = (float) $invoice->invoiced;

            $total['invoiced'] += $invoiced;
            $total['paid'] += $received;
            $total['unpaid'] += (float) $invoice->unpaid;
            $total['weighted'] += $paid[(int) $customerId]['weighted'] ?? 0.0;

            $rows[] = [
                'id' => (int) $customerId,
                'name' => (string) ($invoice->name ?? ''),
                'invoices' => (int) $invoice->invoices,
                'invoiced' => round($invoiced, 2),
                'paid' => round($received, 2),
                'unpaid' => round((float) $invoice->unpaid, 2),
                'average_days' => $received > 0 ? round(($paid[(int) $customerId]['weighted'] ?? 0) / $received, 1) : null,
                'within_30_percent' => $received > 0 ? round(($paid[(int) $customerId]['within_30'] ?? 0) / $received * 100, 1) : null,
            ];
        }

        // Slowest payers first; customers who have paid nothing sort on what they still owe.
        usort($rows, fn (array $a, array $b): int => ($b['average_days'] ?? -1) <=> ($a['average_days'] ?? -1) ?: $b['unpaid'] <=> $a['unpaid']);

        return [
            'rows' => $rows,
            'totals' => [
                'invoiced' => round($total['invoiced'], 2),
                'paid' => round($total['paid'], 2),
                'unpaid' => round($total['unpaid'], 2),
                'average_days' => $total['paid'] > 0 ? round($total['weighted'] / $total['paid'], 1) : null,
                'customers' => count($rows),
            ],
        ];
    }
}
