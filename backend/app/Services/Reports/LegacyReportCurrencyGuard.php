<?php

namespace App\Services\Reports;

use App\Exceptions\SafeValidationException;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * The old management reports have unlabelled historical cost, opening balance
 * and payroll snapshots. Without an FX/cost history, do not guess a conversion.
 */
final class LegacyReportCurrencyGuard
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function assertCurrentCurrency(bool $includePayroll = true): string
    {
        $id = $this->tenant->id();
        $currency = strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));
        $queries = [
            DB::table('financial_documents')->where('organization_id', $id)->whereIn('kind', ['sale_invoice', 'purchase_invoice'])->whereIn('status', IncomeStatementService::LIVE_STATUSES),
            DB::table('cash_movements')->where('organization_id', $id)->where('status', 'posted')->whereNull('reversal_of_id'),
            DB::table('party_adjustments')->where('organization_id', $id)->where('status', 'posted'),
            DB::table('party_settlements')->where('organization_id', $id)->where('status', 'posted'),
        ];
        foreach ($queries as $query) {
            if ($query->where(fn ($q) => $q->whereNull('currency')->orWhere('currency', '!=', $currency))->exists()) {
                $this->unavailable();
            }
        }

        if (! $includePayroll) {
            return $currency;
        }

        // Staff entries do not have their own immutable currency field. Reject
        // a known other currency in current terms or recorded terms history.
        $staff = DB::table('staff_entries')->where('organization_id', $id)
            ->whereNull('deleted_at')->whereIn('kind', ['work', 'overtime', 'bonus', 'allowance', 'monthly_allowance', 'deduction'])
            ->select('staff_member_id');
        if (DB::table('staff_members')->where('organization_id', $id)->whereIn('id', clone $staff)
            ->where(fn ($q) => $q->whereNull('currency')->orWhere('currency', '!=', $currency))->exists()) {
            $this->unavailable();
        }
        foreach (DB::table('staff_entries')->where('organization_id', $id)->whereIn('staff_member_id', $staff)
            ->whereNull('deleted_at')->where('kind', 'terms')->select('terms')->cursor() as $entry) {
            $terms = json_decode((string) $entry->terms, true);
            foreach (['before', 'after'] as $key) {
                $historical = $terms[$key]['currency'] ?? null;
                if ($historical !== null && strtoupper((string) $historical) !== $currency) {
                    $this->unavailable();
                }
            }
        }

        return $currency;
    }

    private function unavailable(): never
    {
        throw SafeValidationException::forField('currency', 'legacy_report_currency_unavailable');
    }
}
