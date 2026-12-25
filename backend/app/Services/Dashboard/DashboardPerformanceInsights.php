<?php

namespace App\Services\Dashboard;

use App\Models\Party;
use App\Services\Finance\FinanceAuthorization;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Dashboard profitability, KPI progress against targets and revenue or cash trends.
 */
class DashboardPerformanceInsights
{
    public const POSTED_DOCUMENT_STATUSES = [
        'issued',
        'partially_paid',
        'paid',
        'overpaid',
    ];

    /**
     * @return array<string, mixed>
     */
    public function profitability(
        Request $request,
        int $organizationId,
    ): array {
        if (
            ! FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.view',
            )
        ) {
            return [
                'visible' => false,
                'revenue' => '0.0000',
                'cogs' => '0.0000',
                'gross_profit' => '0.0000',
                'margin_percent' => '0.00',
                'currency' => '',
                'top_customers' => [],
                'top_products' => [],
            ];
        }

        $start =
            CarbonImmutable::today()
                ->startOfMonth();
        $end =
            CarbonImmutable::today()
                ->endOfMonth();

        $base = DB::table(
            'financial_document_lines as line',
        )
            ->join(
                'financial_documents as document',
                'document.id',
                '=',
                'line.financial_document_id',
            )
            ->leftJoin(
                'products as product',
                'product.id',
                '=',
                'line.product_id',
            )
            ->where(
                'document.organization_id',
                $organizationId,
            )
            ->where(
                'document.kind',
                'sale_invoice',
            )
            ->whereIn(
                'document.status',
                self::POSTED_DOCUMENT_STATUSES,
            )
            ->whereBetween(
                'document.issue_date',
                [
                    $start
                        ->toDateString(),
                    $end
                        ->toDateString(),
                ],
            );

        $summary =
            (clone $base)
                ->selectRaw(
                    'COALESCE(SUM(line.line_subtotal - line.line_discount), 0) as revenue,
                     COALESCE(SUM(line.quantity * COALESCE(line.cost_price_snapshot, product.cost_price, 0)), 0) as cogs,
                     MIN(document.currency) as currency',
                )
                ->first();

        $revenue =
            (float) (
                $summary->revenue
                ?? 0
            );
        $cogs =
            (float) (
                $summary->cogs
                ?? 0
            );
        $profit =
            $revenue - $cogs;
        $margin =
            $revenue > 0
                ? $profit
                    / $revenue
                    * 100
                : 0;

        $topCustomers =
            (clone $base)
                ->leftJoin(
                    'parties as party',
                    'party.id',
                    '=',
                    'document.party_id',
                )
                ->whereNotNull(
                    'document.party_id',
                )
                ->selectRaw(
                    "document.party_id,
                     COALESCE(party.company_name, party.name, CONCAT('#', document.party_id)) as name,
                     SUM(line.line_subtotal - line.line_discount) as revenue,
                     SUM((line.line_subtotal - line.line_discount) - (line.quantity * COALESCE(line.cost_price_snapshot, product.cost_price, 0))) as gross_profit",
                )
                ->groupBy(
                    'document.party_id',
                    'party.company_name',
                    'party.name',
                )
                ->orderByDesc(
                    'gross_profit',
                )
                ->limit(5)
                ->get()
                ->map(
                    fn ($row): array => [
                        'id' => (int) $row
                            ->party_id,
                        'name' => $row->name,
                        'revenue' => number_format(
                            (float) $row
                                ->revenue,
                            4,
                            '.',
                            '',
                        ),
                        'gross_profit' => number_format(
                            (float) $row
                                ->gross_profit,
                            4,
                            '.',
                            '',
                        ),
                        'url' => '/app/parties?focus='
                            .$row
                                ->party_id,
                    ],
                )
                ->values();

        $topProducts =
            (clone $base)
                ->whereNotNull(
                    'line.product_id',
                )
                ->selectRaw(
                    "line.product_id,
                     COALESCE(product.name, line.description, CONCAT('#', line.product_id)) as name,
                     SUM(line.line_subtotal - line.line_discount) as revenue,
                     SUM((line.line_subtotal - line.line_discount) - (line.quantity * COALESCE(line.cost_price_snapshot, product.cost_price, 0))) as gross_profit",
                )
                ->groupBy(
                    'line.product_id',
                    'product.name',
                    'line.description',
                )
                ->orderByDesc(
                    'gross_profit',
                )
                ->limit(5)
                ->get()
                ->map(
                    fn ($row): array => [
                        'id' => (int) $row
                            ->product_id,
                        'name' => $row->name,
                        'revenue' => number_format(
                            (float) $row
                                ->revenue,
                            4,
                            '.',
                            '',
                        ),
                        'gross_profit' => number_format(
                            (float) $row
                                ->gross_profit,
                            4,
                            '.',
                            '',
                        ),
                        'url' => '/app/products?focus='
                            .$row
                                ->product_id,
                    ],
                )
                ->values();

        return [
            'visible' => true,
            'period' => $start->format(
                'Y-m',
            ),
            'revenue' => number_format(
                $revenue,
                4,
                '.',
                '',
            ),
            'cogs' => number_format(
                $cogs,
                4,
                '.',
                '',
            ),
            'gross_profit' => number_format(
                $profit,
                4,
                '.',
                '',
            ),
            'margin_percent' => number_format(
                $margin,
                2,
                '.',
                '',
            ),
            'currency' => (string) (
                $summary->currency
                ?? ''
            ),
            'top_customers' => $topCustomers,
            'top_products' => $topProducts,
        ];
    }

    /**
     * @param  array<string, mixed>  $profitability
     * @return list<array<string, mixed>>
     */
    public function kpiProgress(
        Request $request,
        int $organizationId,
        array $profitability,
    ): array {
        $targets = DB::table(
            'kpi_targets',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'active',
                true,
            )
            ->orderBy('id')
            ->get();

        $monthStart =
            CarbonImmutable::today()
                ->startOfMonth();

        return $targets
            ->map(
                function (
                    $target,
                ) use (
                    $request,
                    $organizationId,
                    $profitability,
                    $monthStart,
                ): array {
                    $current = match (
                        $target->metric
                    ) {
                        'sales_revenue' => FinanceAuthorization::allows(
                            $request->user(),
                            'finance.sales.view',
                        )
                                ? (float) $profitability[
                                    'revenue'
                                ]
                                : 0,
                        'gross_profit' => FinanceAuthorization::allows(
                            $request->user(),
                            'finance.sales.view',
                        )
                                ? (float) $profitability[
                                    'gross_profit'
                                ]
                                : 0,
                        'collections' => FinanceAuthorization::allows(
                            $request->user(),
                            'finance.cash.view',
                        )
                                ? (float) DB::table(
                                    'cash_movements',
                                )
                                    ->where(
                                        'organization_id',
                                        $organizationId,
                                    )
                                    ->where(
                                        'direction',
                                        'incoming',
                                    )
                                    ->where(
                                        'status',
                                        'posted',
                                    )
                                    ->whereBetween(
                                        'movement_date',
                                        [
                                            $monthStart
                                                ->toDateString(),
                                            $monthStart
                                                ->endOfMonth()
                                                ->toDateString(),
                                        ],
                                    )
                                    ->sum(
                                        'amount',
                                    )
                                : 0,
                        'new_customers' => Gate::forUser(
                            $request->user(),
                        )->allows(
                            'viewAny',
                            Party::class,
                        )
                                ? (float) DB::table(
                                    'parties',
                                )
                                    ->where(
                                        'organization_id',
                                        $organizationId,
                                    )
                                    ->whereNull(
                                        'deleted_at',
                                    )
                                    ->whereBetween(
                                        'created_at',
                                        [
                                            $monthStart,
                                            $monthStart
                                                ->endOfMonth(),
                                        ],
                                    )
                                    ->count()
                                : 0,
                        default => 0,
                    };

                    $targetValue =
                        (float) $target
                            ->target_value;

                    return [
                        'id' => (int) $target->id,
                        'metric' => $target->metric,
                        'period' => $target->period,
                        'target_value' => (string) $target
                            ->target_value,
                        'current_value' => number_format(
                            $current,
                            4,
                            '.',
                            '',
                        ),
                        'achievement_percent' => $targetValue > 0
                                ? round(
                                    min(
                                        $current
                                        / $targetValue
                                        * 100,
                                        999.99,
                                    ),
                                    2,
                                )
                                : 0,
                        'currency' => $target->currency,
                    ];
                },
            )
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function trends(
        Request $request,
        int $organizationId,
    ): array {
        $now =
            CarbonImmutable::today();
        $currentStart =
            $now->startOfMonth();
        $currentEnd =
            $now->endOfMonth();
        $previousStart =
            $currentStart
                ->subMonth()
                ->startOfMonth();
        $previousEnd =
            $previousStart
                ->endOfMonth();
        $yearStart =
            $currentStart
                ->subYear();
        $yearEnd =
            $currentEnd
                ->subYear();

        $metrics = [];

        if (
            FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.view',
            )
        ) {
            $metrics[] =
                $this->documentTrend(
                    $organizationId,
                    'sale_invoice',
                    'sales_revenue',
                    $currentStart,
                    $currentEnd,
                    $previousStart,
                    $previousEnd,
                    $yearStart,
                    $yearEnd,
                );
        }

        if (
            FinanceAuthorization::allows(
                $request->user(),
                'finance.purchases.view',
            )
        ) {
            $metrics[] =
                $this->documentTrend(
                    $organizationId,
                    'purchase_invoice',
                    'purchases',
                    $currentStart,
                    $currentEnd,
                    $previousStart,
                    $previousEnd,
                    $yearStart,
                    $yearEnd,
                );
        }

        if (
            FinanceAuthorization::allows(
                $request->user(),
                'finance.cash.view',
            )
        ) {
            $metrics[] =
                $this->cashTrend(
                    $organizationId,
                    $currentStart,
                    $currentEnd,
                    $previousStart,
                    $previousEnd,
                    $yearStart,
                    $yearEnd,
                );
        }

        return $metrics;
    }

    /**
     * @return array<string, mixed>
     */
    public function documentTrend(
        int $organizationId,
        string $kind,
        string $metric,
        CarbonImmutable $currentStart,
        CarbonImmutable $currentEnd,
        CarbonImmutable $previousStart,
        CarbonImmutable $previousEnd,
        CarbonImmutable $yearStart,
        CarbonImmutable $yearEnd,
    ): array {
        $sum = function (
            CarbonImmutable $start,
            CarbonImmutable $end,
        ) use (
            $organizationId,
            $kind,
        ): float {
            return (float) DB::table(
                'financial_documents',
            )
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->where(
                    'kind',
                    $kind,
                )
                ->whereIn(
                    'status',
                    self::POSTED_DOCUMENT_STATUSES,
                )
                ->whereBetween(
                    'issue_date',
                    [
                        $start
                            ->toDateString(),
                        $end
                            ->toDateString(),
                    ],
                )
                ->sum('total');
        };

        $current =
            $sum(
                $currentStart,
                $currentEnd,
            );
        $previous =
            $sum(
                $previousStart,
                $previousEnd,
            );
        $year =
            $sum(
                $yearStart,
                $yearEnd,
            );

        return [
            'metric' => $metric,
            'current' => number_format(
                $current,
                4,
                '.',
                '',
            ),
            'previous_month' => number_format(
                $previous,
                4,
                '.',
                '',
            ),
            'previous_year' => number_format(
                $year,
                4,
                '.',
                '',
            ),
            'vs_previous_month_percent' => $this->deltaPercent(
                $current,
                $previous,
            ),
            'vs_previous_year_percent' => $this->deltaPercent(
                $current,
                $year,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function cashTrend(
        int $organizationId,
        CarbonImmutable $currentStart,
        CarbonImmutable $currentEnd,
        CarbonImmutable $previousStart,
        CarbonImmutable $previousEnd,
        CarbonImmutable $yearStart,
        CarbonImmutable $yearEnd,
    ): array {
        $sum = function (
            CarbonImmutable $start,
            CarbonImmutable $end,
        ) use (
            $organizationId,
        ): float {
            return (float) DB::table(
                'cash_movements',
            )
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->where(
                    'direction',
                    'incoming',
                )
                ->where(
                    'status',
                    'posted',
                )
                ->whereBetween(
                    'movement_date',
                    [
                        $start
                            ->toDateString(),
                        $end
                            ->toDateString(),
                    ],
                )
                ->sum('amount');
        };

        $current =
            $sum(
                $currentStart,
                $currentEnd,
            );
        $previous =
            $sum(
                $previousStart,
                $previousEnd,
            );
        $year =
            $sum(
                $yearStart,
                $yearEnd,
            );

        return [
            'metric' => 'collections',
            'current' => number_format(
                $current,
                4,
                '.',
                '',
            ),
            'previous_month' => number_format(
                $previous,
                4,
                '.',
                '',
            ),
            'previous_year' => number_format(
                $year,
                4,
                '.',
                '',
            ),
            'vs_previous_month_percent' => $this->deltaPercent(
                $current,
                $previous,
            ),
            'vs_previous_year_percent' => $this->deltaPercent(
                $current,
                $year,
            ),
        ];
    }

    public function deltaPercent(
        float $current,
        float $comparison,
    ): ?float {
        if (
            abs(
                $comparison,
            )
            < 0.00001
        ) {
            return null;
        }

        return round(
            (
                $current
                - $comparison
            )
            / abs(
                $comparison,
            )
            * 100,
            2,
        );
    }
}
