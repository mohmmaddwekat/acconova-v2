<?php

namespace App\Services\Reports\Studio;

use App\Services\Reports\IncomeStatementService;
use App\Services\Reports\SalesReportCurrency;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Studio tax center, audit, exception and payroll activity reports.
 */
class ComplianceReports
{
    public function taxCenter(Carbon $from, Carbon $to, ?string $currency): array
    {
        $org = app(TenantContext::class)->id();
        $currency = SalesReportCurrency::resolve($currency);

        $rows = DB::table('financial_documents')
            ->where('organization_id', $org)
            ->where('currency', $currency)
            ->where('issue_date', '>=', $from->toDateString())
            ->where('issue_date', '<', $to->copy()->addDay()->toDateString())
            ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->whereIn('kind', ['sale_invoice', 'purchase_invoice', 'sale_credit_note', 'purchase_credit_note'])
            ->selectRaw('substr(issue_date, 1, 7) as period')
            ->selectRaw("SUM(CASE WHEN kind = 'sale_invoice' THEN tax_total WHEN kind = 'sale_credit_note' THEN -tax_total ELSE 0 END) as sales_tax")
            ->selectRaw("SUM(CASE WHEN kind = 'purchase_invoice' THEN tax_total WHEN kind = 'purchase_credit_note' THEN -tax_total ELSE 0 END) as purchase_tax")
            ->selectRaw("SUM(CASE WHEN kind = 'sale_invoice' AND tax_total = 0 THEN total WHEN kind = 'sale_credit_note' AND tax_total = 0 THEN -total ELSE 0 END) as zero_tax_sales")
            ->selectRaw("SUM(CASE WHEN kind = 'purchase_invoice' AND tax_total = 0 THEN total WHEN kind = 'purchase_credit_note' AND tax_total = 0 THEN -total ELSE 0 END) as zero_tax_purchases")
            ->groupByRaw('substr(issue_date, 1, 7)')
            ->orderBy('period')
            ->get()
            ->map(function ($row) use ($currency): array {
                $salesTax = (float) $row->sales_tax;
                $purchaseTax = (float) $row->purchase_tax;

                return [
                    'period' => $row->period,
                    'currency' => $currency,
                    'sales_tax' => $salesTax,
                    'purchase_tax' => $purchaseTax,
                    'net_tax_position' => $salesTax - $purchaseTax,
                    'zero_tax_sales' => (float) $row->zero_tax_sales,
                    'zero_tax_purchases' => (float) $row->zero_tax_purchases,
                ];
            });

        return [
            'columns' => ['period', 'currency', 'sales_tax', 'purchase_tax', 'net_tax_position', 'zero_tax_sales', 'zero_tax_purchases'],
            'rows' => $rows,
            'available_currencies' => app(SalesAnalysisReports::class)->documentCurrencies(),
            'meta' => [
                'currency' => $currency,
                'sales_tax' => (float) $rows->sum('sales_tax'),
                'purchase_tax' => (float) $rows->sum('purchase_tax'),
                'net_tax_position' => (float) $rows->sum('net_tax_position'),
                'basis' => 'recorded_document_tax_not_tax_return_or_exemption_classification',
            ],
        ];
    }

    public function auditReport(Carbon $from, Carbon $to): array
    {
        $org = app(TenantContext::class)->id();

        $rows = DB::table('finance_audit_events as audit')
            ->leftJoin('users as user', 'user.id', '=', 'audit.created_by')
            ->where('audit.organization_id', $org)
            ->whereBetween('audit.created_at', [$from, $to])
            ->select([
                'audit.id',
                'audit.auditable_type',
                'audit.auditable_id',
                'audit.action',
                'audit.reason',
                'audit.before_payload',
                'audit.after_payload',
                'audit.created_at',
                'user.name as changed_by',
            ])
            ->latest('audit.id')
            ->limit(500)
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'auditable_type' => $row->auditable_type,
                'auditable_id' => (int) $row->auditable_id,
                'action' => $row->action,
                'reason' => $row->reason,
                'before_payload' => $row->before_payload,
                'after_payload' => $row->after_payload,
                'changed_by' => $row->changed_by,
                'created_at' => $row->created_at,
            ]);

        return [
            'columns' => [
                'id',
                'auditable_type',
                'auditable_id',
                'action',
                'reason',
                'before_payload',
                'after_payload',
                'changed_by',
                'created_at',
            ],
            'rows' => $rows,
        ];
    }

    public function exceptionReport(Carbon $from, Carbon $to, array $exception): array
    {
        $metric = $exception['metric'] ?? 'margin';
        $operator = $exception['operator'] ?? 'lt';
        $value = (float) ($exception['value'] ?? ($metric === 'overdue_days' ? 30 : 10));

        $base = match ($metric) {
            'stock' => collect(app(InventoryAndSupplierReports::class)->stockValuation($to)['rows'])
                ->map(fn ($row) => (array) $row)
                ->map(fn ($row) => [...$row, '_metric' => (float) $row['on_hand']]),
            'discount' => collect(app(SalesAnalysisReports::class)->discountAnalysis($from, $to)['rows'])
                ->map(fn ($row) => (array) $row)
                ->map(fn ($row) => [...$row, '_metric' => (float) $row['discount_percent']]),
            'overdue_days' => DB::table('financial_documents as doc')
                ->leftJoin('parties as party', 'party.id', '=', 'doc.party_id')
                ->where('doc.organization_id', app(TenantContext::class)->id())
                ->where('doc.kind', 'sale_invoice')
                ->whereNotIn('doc.status', ['draft', 'voided', 'superseded'])
                ->where('doc.balance_due', '>', 0)
                ->whereNotNull('doc.due_date')
                ->whereDate('doc.due_date', '<', today())
                ->selectRaw('doc.number, doc.due_date, doc.balance_due, doc.currency')
                ->selectRaw("COALESCE(party.company_name, party.name, 'Unassigned') as customer")
                ->selectRaw('DATEDIFF(CURRENT_DATE, doc.due_date) as overdue_days')
                ->get()
                ->map(fn ($row) => [...((array) $row), '_metric' => (float) $row->overdue_days]),
            default => collect(app(FinancialAnalysisReports::class)->profitability($from, $to, 'customer')['rows'])
                ->map(fn ($row) => [...$row, '_metric' => $row['margin_percent']]),
        };

        $passes = fn (float $candidate): bool => match ($operator) {
            'gt' => $candidate > $value,
            'gte' => $candidate >= $value,
            'lte' => $candidate <= $value,
            default => $candidate < $value,
        };

        $rows = collect($base)
            ->filter(fn ($row): bool => $row['_metric'] !== null && $passes((float) $row['_metric']))
            ->map(function ($row): array {
                $row = (array) $row;
                unset($row['_metric']);

                return $row;
            })
            ->values();

        return [
            'columns' => $rows->isEmpty() ? [] : array_keys($rows->first()),
            'rows' => $rows,
            'meta' => [
                'metric' => $metric,
                'operator' => $operator,
                'threshold' => $value,
            ],
        ];
    }

    public function staffPayrollActivity(Carbon $from, Carbon $to): array
    {
        $org = app(TenantContext::class)->id();
        $entries = DB::table('staff_entries as entry')
            ->join('staff_members as staff', function ($join): void {
                $join->on('staff.id', '=', 'entry.staff_member_id')->on('staff.organization_id', '=', 'entry.organization_id');
            })
            ->leftJoin('departments as department', function ($join): void {
                $join->on('department.id', '=', 'staff.department_id')->on('department.organization_id', '=', 'staff.organization_id');
            })
            ->where('entry.organization_id', $org)->whereNull('entry.deleted_at')->where('entry.kind', '!=', 'terms')
            ->where('entry.occurred_on', '>=', $from->toDateString())
            ->where('entry.occurred_on', '<', $to->copy()->addDay()->toDateString())
            ->get(['entry.staff_member_id', 'entry.terms', 'entry.kind', 'entry.amount', 'staff.name', 'department.name as department']);
        $knownKinds = ['work', 'bonus', 'allowance', 'monthly_allowance', 'overtime', 'deduction', 'advance', 'payment'];
        $classified = $entries->map(function (object $entry): object {
            $terms = json_decode((string) $entry->terms, true);
            $currency = is_array($terms) ? ($terms['currency'] ?? null) : null;
            $entry->recorded_currency = is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency) === 1 ? $currency : 'unknown';

            return $entry;
        });
        $rows = $classified->groupBy(fn ($entry): string => $entry->staff_member_id.':'.$entry->recorded_currency)
            ->map(function (Collection $group) use ($knownKinds): array {
                $first = $group->first();
                $knownCurrency = $first->recorded_currency !== 'unknown';
                $sums = $group->whereIn('kind', $knownKinds)->groupBy('kind')->map(fn (Collection $items): float => (float) $items->sum('amount'));
                $gross = (float) $sums->get('work', 0) + (float) $sums->get('bonus', 0)
                    + (float) $sums->get('allowance', 0) + (float) $sums->get('monthly_allowance', 0) + (float) $sums->get('overtime', 0);

                return [
                    'employee' => $first->name,
                    'current_department' => $first->department,
                    'currency' => $first->recorded_currency,
                    'entries_count' => $group->count(),
                    'booked_work' => $knownCurrency ? (float) $sums->get('work', 0) : null,
                    'booked_bonus' => $knownCurrency ? (float) $sums->get('bonus', 0) : null,
                    'booked_allowance' => $knownCurrency ? (float) $sums->get('allowance', 0) + (float) $sums->get('monthly_allowance', 0) : null,
                    'booked_overtime' => $knownCurrency ? (float) $sums->get('overtime', 0) : null,
                    'booked_gross' => $knownCurrency ? $gross : null,
                    'booked_deductions' => $knownCurrency ? -(float) $sums->get('deduction', 0) : null,
                    'booked_advances' => $knownCurrency ? -(float) $sums->get('advance', 0) : null,
                    'booked_payments' => $knownCurrency ? -(float) $sums->get('payment', 0) : null,
                    'period_ledger_change' => $knownCurrency && $group->whereNotIn('kind', $knownKinds)->isEmpty() ? (float) $sums->sum() : null,
                    'unclassified_entries' => $group->whereNotIn('kind', $knownKinds)->count(),
                ];
            })->sortBy('employee')->values();

        return [
            'columns' => ['employee', 'current_department', 'currency', 'entries_count', 'booked_work', 'booked_bonus', 'booked_allowance', 'booked_overtime', 'booked_gross', 'booked_deductions', 'booked_advances', 'booked_payments', 'period_ledger_change', 'unclassified_entries'],
            'rows' => $rows,
            'meta' => [
                'unknown_currency_entries' => $classified->where('recorded_currency', 'unknown')->count(),
                'basis' => 'recorded_staff_ledger_activity_not_recalculated_salary_or_outstanding_balance',
            ],
        ];
    }
}
