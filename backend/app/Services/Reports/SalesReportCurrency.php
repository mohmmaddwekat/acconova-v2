<?php

namespace App\Services\Reports;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class SalesReportCurrency
{
    public static function resolve(?string $currency): string
    {
        return $currency ?? strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
    }

    /** Currency choices come only from this organization's live sales and standalone customer reductions. */
    public static function available(): array
    {
        $organization = app(TenantContext::class)->id();
        $documents = DB::table('financial_documents')->where('organization_id', $organization)
            ->where('kind', 'sale_invoice')->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->distinct()->pluck('currency');
        $adjustments = DB::table('party_adjustments')->where('organization_id', $organization)
            ->where('status', 'posted')->whereNull('offset_group')->where('side', 'customer')->where('direction', 'we_owe')
            ->distinct()->pluck('currency');

        return $documents->merge($adjustments)->push(self::resolve(null))
            ->filter(fn ($code): bool => is_string($code) && preg_match('/^[A-Z]{3}$/', $code) === 1)
            ->unique()->sort()->values()->all();
    }
}
