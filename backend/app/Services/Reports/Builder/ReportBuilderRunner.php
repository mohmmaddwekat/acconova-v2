<?php

namespace App\Services\Reports\Builder;

use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Runs a saved or ad-hoc builder report.
 */
class ReportBuilderRunner
{
    /**
     * Execute a saved or unsaved report definition using whitelisted fields.
     */
    public function run(
        Request $request,
    ): JsonResponse {
        $data =
            app(ReportBuilderRequests::class)->validatedExecution(
                $request,
            );

        app(ReportBuilderDatasets::class)->assertDatasetAccess(
            $request,
            $data['dataset'],
        );

        $definition =
            app(ReportBuilderDatasets::class)->datasets()[
                $data['dataset']
            ];

        $query =
            app(ReportBuilderDatasets::class)->baseQuery(
                $data['dataset'],
                app(
                    TenantContext::class,
                )->id(),
            );

        foreach (
            $data['filters']
            ?? [] as $filter
        ) {
            app(ReportBuilderDatasets::class)->applyFilter(
                $query,
                $definition,
                $filter,
            );
        }

        $columns =
            collect(
                $data['columns'],
            )
                ->unique()
                ->values()
                ->all();

        /*
         * The screen shows at most the first 1000 rows, but the totals must cover every record the filters match.
         * They are summed in the database, not from the rows that came back.
         */
        $numberColumns = collect($columns)
            ->filter(fn (string $column): bool => $definition['columns'][$column]['type'] === 'number')
            ->values();

        $sumSelects = $numberColumns
            ->map(fn (string $column): string => 'COALESCE(SUM('.$definition['columns'][$column]['expression'].'), 0) as sum_'.$column)
            ->implode(', ');

        $aggregate = (clone $query)
            ->selectRaw('COUNT(*) as matching_rows'.($sumSelects !== '' ? ', '.$sumSelects : ''))
            ->first();

        $totalCount = (int) ($aggregate->matching_rows ?? 0);
        $overallTotals = [];

        foreach ($numberColumns as $column) {
            $overallTotals[$column] = number_format((float) ($aggregate->{'sum_'.$column} ?? 0), 4, '.', '');
        }

        $groupAggregates = collect();

        if (! empty($data['group_by']) && isset($definition['columns'][$data['group_by']])) {
            $groupExpression = $definition['columns'][$data['group_by']]['expression'];

            $groupAggregates = (clone $query)
                ->selectRaw($groupExpression.' as group_key, COUNT(*) as matching_rows'.($sumSelects !== '' ? ', '.$sumSelects : ''))
                ->groupByRaw($groupExpression)
                ->get()
                ->keyBy(fn ($row): string => (string) ($row->group_key ?? '—'));
        }

        $selects = collect(
            $columns,
        )
            ->map(
                fn (
                    string $column,
                ) => DB::raw(
                    $definition[
                        'columns'
                    ][$column][
                        'expression'
                    ]
                    .' as '
                    .$column,
                ),
            )
            ->all();

        $query->select(
            $selects,
        );

        if (
            ! empty(
                $data['sort_by']
            )
        ) {
            $sortColumn =
                $data['sort_by'];

            $query->orderByRaw(
                $definition[
                    'columns'
                ][$sortColumn][
                    'expression'
                ]
                .' '
                .strtoupper(
                    $data[
                        'sort_direction'
                    ]
                    ?? 'asc',
                ),
            );
        }

        $rows =
            $query
                ->limit(1000)
                ->get()
                ->map(
                    fn ($row): array => (array) $row,
                )
                ->values();

        $groupBy =
            $data['group_by']
            ?? null;

        $numericColumns =
            collect(
                $columns,
            )
                ->filter(
                    fn (
                        string $column,
                    ): bool => $definition[
                            'columns'
                        ][$column][
                            'type'
                        ]
                        === 'number',
                )
                ->values();

        $groups =
            $groupBy
                ? $rows
                    ->groupBy(
                        fn (
                            array $row,
                        ) => (string) (
                            $row[
                                $groupBy
                            ]
                            ?? '—'
                        ),
                    )
                    ->map(
                        function (
                            $groupRows,
                            $key,
                        ) use (
                            $numericColumns,
                        ): array {
                            $totals = [];

                            foreach (
                                $numericColumns as $column
                            ) {
                                $totals[
                                    $column
                                ] =
                                    number_format(
                                        (float) collect(
                                            $groupRows,
                                        )->sum(
                                            fn (
                                                array $row,
                                            ): float => (float) (
                                                $row[
                                                    $column
                                                ]
                                                ?? 0
                                            ),
                                        ),
                                        4,
                                        '.',
                                        '',
                                    );
                            }

                            return [
                                'key' => $key,
                                'count' => count(
                                    $groupRows,
                                ),
                                'totals' => $totals,
                                'rows' => array_values(
                                    $groupRows
                                        ->all(),
                                ),
                            ];
                        },
                    )
                    ->values()
                : collect();

        if ($groupAggregates->isNotEmpty()) {
            $shown = $groups->keyBy('key');

            $groups = $groupAggregates
                ->map(function ($row, string $key) use ($shown, $numberColumns): array {
                    $totals = [];

                    foreach ($numberColumns as $column) {
                        $totals[$column] = number_format((float) ($row->{'sum_'.$column} ?? 0), 4, '.', '');
                    }

                    return [
                        'key' => $key,
                        'count' => (int) $row->matching_rows,
                        'totals' => $totals,
                        'rows' => $shown->has($key) ? $shown[$key]['rows'] : [],
                    ];
                })
                ->values();
        }

        return response()->json([
            'data' => [
                'columns' => collect(
                    $columns,
                )
                    ->map(
                        fn (
                            string $column,
                        ): array => [
                            'key' => $column,
                            'label' => $definition[
                                    'columns'
                                ][$column][
                                    'label'
                                ],
                            'type' => $definition[
                                    'columns'
                                ][$column][
                                    'type'
                                ],
                        ],
                    )
                    ->values(),
                'rows' => $rows,
                'groups' => $groups,
                'group_by' => $groupBy,
                'limited' => $totalCount > $rows->count(),
                'total_count' => $totalCount,
                'totals' => $overallTotals,
            ],
        ]);
    }
}
