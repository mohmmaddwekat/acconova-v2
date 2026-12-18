<?php

namespace App\Http\Controllers\Reports;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * What every report endpoint needs first: the viewer may see reports, and the dates they asked for.
 */
trait ResolvesReportRange
{
    private function authorizeReports(Request $request): void
    {
        abort_unless(WorkspaceFeaturePermissions::allows($request->user(), 'reports.view'), 403);
    }

    private function authorizeLegacyManagementSources(Request $request, bool $includeCostsAndPayroll = true): void
    {
        $sources = ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'];
        if ($includeCostsAndPayroll) {
            $sources[] = 'inventory.view';
            $sources[] = 'staff.view';
        }

        foreach ($sources as $source) {
            WorkspaceFeaturePermissions::authorize($request->user(), $source);
        }
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function range(Request $request, CarbonImmutable $defaultFrom): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::parse($data['from'] ?? $defaultFrom->toDateString())->startOfDay();
        $to = CarbonImmutable::parse($data['to'] ?? CarbonImmutable::today()->toDateString())->startOfDay();

        return [$from, $to];
    }
}
