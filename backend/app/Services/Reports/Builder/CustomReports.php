<?php

namespace App\Services\Reports\Builder;

use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomReports
{
    /**
     * Return available report datasets and reports visible to the current user.
     */
    public function index(
        Request $request,
    ): JsonResponse {
        $organizationId =
            app(TenantContext::class)
                ->id();

        $available = collect(
            app(ReportBuilderDatasets::class)->datasets(),
        )
            ->filter(
                fn (
                    array $dataset,
                    string $key,
                ): bool => app(ReportBuilderDatasets::class)->canUseDataset(
                    $request,
                    $key,
                ),
            )
            ->map(
                fn (
                    array $dataset,
                    string $key,
                ): array => [
                    'key' => $key,
                    'label' => $dataset['label'],
                    'columns' => collect(
                        $dataset['columns'],
                    )
                        ->map(
                            fn (
                                array $column,
                                string $columnKey,
                            ): array => [
                                'key' => $columnKey,
                                'label' => $column['label'],
                                'type' => $column['type'],
                            ],
                        )
                        ->values(),
                ],
            )
            ->values();

        $reports = DB::table(
            'custom_reports',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                function (
                    $query,
                ) use ($request): void {
                    $query
                        ->where(
                            'created_by',
                            $request
                                ->user()
                                ->id,
                        )
                        ->orWhere(
                            'shared',
                            true,
                        );
                },
            )
            ->latest('id')
            ->get()
            ->map(
                fn ($row): array => app(ReportBuilderRequests::class)->presentReport(
                    $row,
                    $request->user()->id,
                ),
            );

        return response()->json([
            'datasets' => $available,
            'reports' => $reports,
        ]);
    }

    /**
     * Save a reusable report definition.
     */
    public function store(
        Request $request,
    ): JsonResponse {
        $data =
            app(ReportBuilderRequests::class)->validatedReport(
                $request,
            );

        app(ReportBuilderDatasets::class)->assertDatasetAccess(
            $request,
            $data['dataset'],
        );

        $organizationId =
            app(TenantContext::class)
                ->id();

        $id = DB::table(
            'custom_reports',
        )->insertGetId([
            'organization_id' => $organizationId,
            'created_by' => $request->user()->id,
            'name' => $data['name'],
            'dataset' => $data['dataset'],
            'columns' => json_encode(
                $data['columns'],
                JSON_THROW_ON_ERROR,
            ),
            'filters' => json_encode(
                $data['filters']
                ?? [],
                JSON_THROW_ON_ERROR,
            ),
            'group_by' => $data['group_by']
                ?? null,
            'sort_by' => $data['sort_by']
                ?? null,
            'sort_direction' => $data['sort_direction']
                ?? 'asc',
            'shared' => (bool) (
                $data['shared']
                ?? false
            ),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->saveVersion(
            $id,
            $request->user()->id,
        );

        return response()->json([
            'data' => app(ReportBuilderRequests::class)->presentReport(
                DB::table(
                    'custom_reports',
                )
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->where(
                        'id',
                        $id,
                    )
                    ->first(),
            ),
        ], 201);
    }

    /**
     * Update a report owned by the current user.
     */
    public function update(
        Request $request,
        string $report,
    ): JsonResponse {
        $organizationId =
            app(TenantContext::class)
                ->id();

        $current = DB::table(
            'custom_reports',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'created_by',
                $request->user()->id,
            )
            ->where(
                'id',
                (int) $report,
            )
            ->first();

        abort_unless(
            $current,
            404,
        );

        $data =
            app(ReportBuilderRequests::class)->validatedReport(
                $request,
            );

        app(ReportBuilderDatasets::class)->assertDatasetAccess(
            $request,
            $data['dataset'],
        );

        DB::table(
            'custom_reports',
        )
            ->where(
                'id',
                $current->id,
            )
            ->update([
                'name' => $data['name'],
                'dataset' => $data['dataset'],
                'columns' => json_encode(
                    $data['columns'],
                    JSON_THROW_ON_ERROR,
                ),
                'filters' => json_encode(
                    $data['filters']
                    ?? [],
                    JSON_THROW_ON_ERROR,
                ),
                'group_by' => $data['group_by']
                    ?? null,
                'sort_by' => $data['sort_by']
                    ?? null,
                'sort_direction' => $data['sort_direction']
                    ?? 'asc',
                'shared' => (bool) (
                    $data['shared']
                    ?? false
                ),
                'updated_at' => now(),
            ]);

        $this->saveVersion(
            (int) $current->id,
            $request->user()->id,
        );

        return response()->json([
            'data' => app(ReportBuilderRequests::class)->presentReport(
                DB::table(
                    'custom_reports',
                )
                    ->where(
                        'id',
                        $current->id,
                    )
                    ->first(),
            ),
        ]);
    }

    /**
     * Delete a report owned by the current user.
     */
    public function destroy(
        Request $request,
        string $report,
    ): JsonResponse {
        $organizationId =
            app(TenantContext::class)
                ->id();

        $deleted = DB::table(
            'custom_reports',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'created_by',
                $request->user()->id,
            )
            ->where(
                'id',
                (int) $report,
            )
            ->delete();

        abort_unless(
            $deleted > 0,
            404,
        );

        return response()->json([
            'ok' => true,
        ]);
    }

    public function versions(
        Request $request,
        string $report,
    ): JsonResponse {
        $organizationId = app(TenantContext::class)->id();

        $exists = DB::table('custom_reports')
            ->where('organization_id', $organizationId)
            ->where('id', (int) $report)
            ->where(function ($query) use ($request): void {
                $query->where('created_by', $request->user()->id)
                    ->orWhere('shared', true);
            })
            ->exists();

        abort_unless($exists, 404);

        $versions = DB::table('report_versions')
            ->where('organization_id', $organizationId)
            ->where('report_id', (int) $report)
            ->latest('version')
            ->get()
            ->map(function ($row): array {
                return [
                    ...((array) $row),
                    'definition' => json_decode($row->definition, true) ?: [],
                ];
            });

        return response()->json(['data' => $versions]);
    }

    public function restoreVersion(
        Request $request,
        string $report,
        string $version,
    ): JsonResponse {
        $organizationId = app(TenantContext::class)->id();

        $current = DB::table('custom_reports')
            ->where('organization_id', $organizationId)
            ->where('created_by', $request->user()->id)
            ->where('id', (int) $report)
            ->first();

        abort_unless($current, 404);

        $row = DB::table('report_versions')
            ->where('organization_id', $organizationId)
            ->where('report_id', (int) $report)
            ->where('version', (int) $version)
            ->first();

        abort_unless($row, 404);
        $definition = json_decode($row->definition, true) ?: [];

        DB::table('custom_reports')
            ->where('id', (int) $report)
            ->update([
                'name' => $definition['name'] ?? $current->name,
                'dataset' => $definition['dataset'] ?? $current->dataset,
                'columns' => json_encode($definition['columns'] ?? [], JSON_THROW_ON_ERROR),
                'filters' => json_encode($definition['filters'] ?? [], JSON_THROW_ON_ERROR),
                'group_by' => $definition['group_by'] ?? null,
                'sort_by' => $definition['sort_by'] ?? null,
                'sort_direction' => $definition['sort_direction'] ?? 'asc',
                'shared' => (bool) ($definition['shared'] ?? false),
                'configuration' => array_key_exists('configuration', $definition)
                    ? json_encode($definition['configuration'], JSON_THROW_ON_ERROR)
                    : $current->configuration,
                'visualization' => array_key_exists('visualization', $definition)
                    ? json_encode($definition['visualization'], JSON_THROW_ON_ERROR)
                    : $current->visualization,
                'updated_at' => now(),
            ]);

        $this->saveVersion((int) $report, $request->user()->id);

        return response()->json([
            'data' => app(ReportBuilderRequests::class)->presentReport(
                DB::table('custom_reports')->where('id', (int) $report)->first(),
                $request->user()->id,
            ),
        ]);
    }

    private function saveVersion(
        int $reportId,
        int $userId,
    ): void {
        $organizationId = app(TenantContext::class)->id();
        $report = DB::table('custom_reports')
            ->where('organization_id', $organizationId)
            ->where('id', $reportId)
            ->first();

        if (! $report) {
            return;
        }

        $version = ((int) DB::table('report_versions')
            ->where('report_id', $reportId)
            ->max('version')) + 1;

        DB::table('report_versions')->insert([
            'organization_id' => $organizationId,
            'report_id' => $reportId,
            'created_by' => $userId,
            'version' => $version,
            'definition' => json_encode(app(ReportBuilderRequests::class)->presentReport($report), JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
