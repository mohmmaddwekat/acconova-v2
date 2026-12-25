<?php

namespace App\Services\Reports\Studio;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudioWorkspace
{
    public function index(Request $request): JsonResponse
    {
        $org = app(TenantContext::class)->id();
        $user = $request->user();
        $canViewSales = WorkspaceFeaturePermissions::allows($user, 'finance.sales.view');

        return response()->json([
            'features' => $this->catalog(),
            'snapshots' => DB::table('report_snapshots')->where('organization_id', $org)->latest('id')->limit(20)->get()
                ->filter(function ($row) use ($request): bool {
                    $definition = json_decode($row->definition, true) ?: [];
                    $payload = json_decode($row->payload, true) ?: [];
                    $feature = $definition['feature'] ?? null;

                    return is_string($feature) && $feature === ($payload['feature'] ?? null)
                        && $this->canViewFeature($request, $feature)
                        && (! in_array($feature, self::CURRENCY_FEATURES, true) || ($payload['meta']['currency_schema'] ?? null) === 1)
                        && (! in_array($feature, self::PROFIT_FEATURES, true) || ($payload['meta']['profit_schema'] ?? null) === 1)
                        && (! in_array($feature, self::STOCK_EVIDENCE_FEATURES, true) || ($payload['meta']['stock_evidence_schema'] ?? null) === 1);
                })->values(),
            'presets' => DB::table('report_filter_presets')->where('organization_id', $org)->where('user_id', $user->id)->latest('id')->get(),
            'boards' => DB::table('report_boards')->where('organization_id', $org)
                ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('shared', true))
                ->latest('id')->get()->map(function ($row) {
                    $row->layout = json_decode($row->layout ?: '[]', true) ?: [];

                    return $row;
                }),
            'reports' => DB::table('custom_reports')
                ->where('organization_id', $org)
                ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('shared', true))
                ->orderBy('name')
                ->get()
                ->map(fn ($row): array => [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'dataset' => $row->dataset,
                    'columns' => json_decode($row->columns ?: '[]', true) ?: [],
                    'filters' => json_decode($row->filters ?: '[]', true) ?: [],
                    'group_by' => $row->group_by,
                    'sort_by' => $row->sort_by,
                    'sort_direction' => $row->sort_direction,
                    'shared' => (bool) $row->shared,
                    'can_edit' => (int) $row->created_by === (int) $user->id,
                    'visualization' => $row->visualization
                        ? (json_decode($row->visualization, true) ?: null)
                        : null,
                    'configuration' => $row->configuration
                        ? (json_decode($row->configuration, true) ?: null)
                        : null,
                ]),
            'annotations' => DB::table('report_annotations as annotation')
                ->leftJoin('users as creator', 'creator.id', '=', 'annotation.created_by')
                ->where('annotation.organization_id', $org)
                ->latest('annotation.id')
                ->limit(30)
                ->get([
                    'annotation.*',
                    'creator.name as creator_name',
                ]),
            'comments' => DB::table('report_comments as comment')
                ->leftJoin('users as creator', 'creator.id', '=', 'comment.created_by')
                ->where('comment.organization_id', $org)
                ->latest('comment.id')
                ->limit(30)
                ->get([
                    'comment.*',
                    'creator.name as creator_name',
                ])
                ->map(function ($row) {
                    $row->mentions = json_decode($row->mentions ?: '[]', true) ?: [];

                    return $row;
                }),
            'approvals' => DB::table('report_approvals as approval')
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'approval.reviewed_by')
                ->where('approval.organization_id', $org)
                ->latest('approval.id')
                ->limit(30)
                ->get([
                    'approval.*',
                    'reviewer.name as reviewer_name',
                ]),
            'members' => DB::table('memberships as membership')
                ->join('users as user', 'user.id', '=', 'membership.user_id')
                ->where('membership.organization_id', $org)
                ->orderBy('user.name')
                ->get([
                    'user.id',
                    'user.name',
                ]),
            'targets' => $canViewSales ? DB::table('report_dimension_targets')
                ->where('organization_id', $org)
                ->latest('id')
                ->limit(200)
                ->get() : [],
        ]);
    }

    public function saveVisualization(Request $request, array $data): JsonResponse
    {

        $updated = DB::table('custom_reports')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('id', $data['report_id'])
            ->where(function ($query) use ($request): void {
                $query->where('created_by', $request->user()->id)
                    ->orWhere('shared', true);
            })
            ->update([
                'visualization' => json_encode([
                    'type' => $data['type'],
                    'x' => $data['x'] ?? null,
                    'y' => $data['y'] ?? null,
                ], JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);

        abort_unless($updated > 0, 404);

        $this->saveReportVersion(
            (int) $data['report_id'],
            (int) $request->user()->id,
        );

        return response()->json(['ok' => true]);
    }

    public function saveConfiguration(Request $request, array $data): JsonResponse
    {

        $updated = DB::table('custom_reports')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('id', $data['report_id'])
            ->where('created_by', $request->user()->id)
            ->update([
                'configuration' => json_encode(
                    $data['configuration'],
                    JSON_THROW_ON_ERROR,
                ),
                'updated_at' => now(),
            ]);

        abort_unless($updated > 0, 404);

        $this->saveReportVersion(
            (int) $data['report_id'],
            (int) $request->user()->id,
        );

        return response()->json(['ok' => true]);
    }

    public function annotation(Request $request, array $data): JsonResponse
    {
        return $this->storeTextItem($request, $data, 'report_annotations', true);
    }

    public function comment(Request $request, array $data): JsonResponse
    {
        return $this->storeTextItem($request, $data, 'report_comments', false);
    }

    private function storeTextItem(
        Request $request,
        array $data,
        string $table,
        bool $annotation,
    ): JsonResponse {

        $organizationId = app(TenantContext::class)->id();

        $row = [
            'organization_id' => $organizationId,
            'report_id' => $data['report_id'] ?? null,
            'created_by' => $request->user()->id,
            'anchor_key' => $data['anchor_key'] ?? null,
            'body' => $data['body'],
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($annotation) {
            $row['period_date'] = $data['period_date'] ?? null;
        } else {
            $mentions = collect($data['mentions'] ?? [])
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values();

            $validMentions = DB::table('memberships')
                ->where('organization_id', $organizationId)
                ->whereIn('user_id', $mentions->all())
                ->pluck('user_id')
                ->map(fn ($id): int => (int) $id)
                ->values();

            $row['mentions'] = json_encode(
                $validMentions->all(),
                JSON_THROW_ON_ERROR,
            );
        }

        $id = DB::table($table)->insertGetId($row);

        if (! $annotation) {
            $reportName = null;

            if (! empty($data['report_id'])) {
                $reportName = DB::table('custom_reports')
                    ->where('organization_id', $organizationId)
                    ->where('id', (int) $data['report_id'])
                    ->value('name');
            }

            $senderName = (string) ($request->user()->name ?? 'Team member');

            foreach ($validMentions ?? collect() as $mentionedUserId) {
                if ((int) $mentionedUserId === (int) $request->user()->id) {
                    continue;
                }

                DB::table('workspace_notifications')->insertOrIgnore([
                    'organization_id' => $organizationId,
                    'user_id' => (int) $mentionedUserId,
                    'event_key' => 'report-comment:'.$id.':'.$mentionedUserId,
                    'kind' => 'report_mention',
                    'category' => 'activity',
                    'data' => json_encode([
                        'name' => $senderName,
                        'detail' => $reportName
                            ?: ($data['anchor_key'] ?? 'Report'),
                    ], JSON_THROW_ON_ERROR),
                    'url' => '/app/reports/studio',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return response()->json(['id' => $id], 201);
    }

    public function approval(Request $request, array $data): JsonResponse
    {

        DB::table('report_approvals')->updateOrInsert(
            [
                'organization_id' => app(TenantContext::class)->id(),
                'report_id' => $data['report_id'],
            ],
            [
                'reviewed_by' => $request->user()->id,
                'status' => $data['status'],
                'note' => $data['note'] ?? null,
                'reviewed_at' => $data['status'] === 'pending' ? null : now(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function saveTarget(Request $request, array $data): JsonResponse
    {

        $organizationId = app(TenantContext::class)->id();

        $isMember = DB::table('memberships')
            ->where('organization_id', $organizationId)
            ->where('user_id', $data['dimension_id'])
            ->exists();

        abort_unless($isMember, 422);

        DB::table('report_dimension_targets')->updateOrInsert(
            [
                'organization_id' => $organizationId,
                'dimension_type' => $data['dimension_type'],
                'dimension_id' => $data['dimension_id'],
                'metric' => $data['metric'],
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
            ],
            [
                'target_value' => $data['target_value'],
                'currency' => isset($data['currency'])
                    ? strtoupper($data['currency'])
                    : null,
                'created_by' => $request->user()->id,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function preset(Request $request, array $data): JsonResponse
    {

        $id = DB::table('report_filter_presets')->insertGetId([
            'organization_id' => app(TenantContext::class)->id(),
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'scope' => $data['scope'] ?? 'reports',
            'filters' => json_encode($data['filters'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }

    public function board(Request $request, array $data): JsonResponse
    {

        $id = DB::table('report_boards')->insertGetId([
            'organization_id' => app(TenantContext::class)->id(),
            'created_by' => $request->user()->id,
            'name' => $data['name'],
            'layout' => json_encode($data['layout'], JSON_THROW_ON_ERROR),
            'shared' => (bool) ($data['shared'] ?? false),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }

    private function saveReportVersion(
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

        $definition = [
            ...((array) $report),
            'columns' => json_decode($report->columns ?: '[]', true) ?: [],
            'filters' => json_decode($report->filters ?: '[]', true) ?: [],
            'configuration' => $report->configuration
                ? (json_decode($report->configuration, true) ?: null)
                : null,
            'visualization' => $report->visualization
                ? (json_decode($report->visualization, true) ?: null)
                : null,
        ];

        DB::table('report_versions')->insert([
            'organization_id' => $organizationId,
            'report_id' => $reportId,
            'created_by' => $userId,
            'version' => $version,
            'definition' => json_encode($definition, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function canViewFeature(Request $request, string $feature): bool
    {
        return app(StudioReportRunner::class)->canViewFeature($request, $feature);
    }

    private function canViewReports(Request $request): bool
    {
        return app(StudioReportRunner::class)->canViewReports($request);
    }

    private function runnableFeatures(): array
    {
        return app(StudioReportRunner::class)->runnableFeatures();
    }

    private function catalog(): array
    {
        return app(StudioReportRunner::class)->catalog();
    }
}
