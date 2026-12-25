<?php

namespace App\Services\Workspace\Customization;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomizationSettings
{
    public function index(
        Request $request,
    ): JsonResponse {
        $this->authorizeSettings();

        $organizationId = app(
            TenantContext::class,
        )->id();

        return response()->json([
            'fields' => DB::table(
                'custom_field_definitions',
            )
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->orderBy('entity_type')
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->map(fn ($row): array => [
                    ...((array) $row),
                    'options' => $row->options
                        ? json_decode(
                            $row->options,
                            true,
                        )
                        : [],
                ]),
            'statuses' => DB::table(
                'custom_status_definitions',
            )
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->orderBy('entity_type')
                ->orderBy('position')
                ->orderBy('id')
                ->get(),
            'approval_rules' => DB::table(
                'approval_rules',
            )
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->orderBy('priority')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function storeField(
        Request $request,
    ): JsonResponse {
        $this->authorizeSettings();

        $organizationId = app(
            TenantContext::class,
        )->id();

        $data = app(CustomizationPayloads::class)->fieldData(
            $request,
            $organizationId,
        );

        $id = DB::table(
            'custom_field_definitions',
        )->insertGetId([
            'organization_id' => $organizationId,
            ...$data,
            'options' => json_encode(
                $data['options'] ?? [],
                JSON_THROW_ON_ERROR,
            ),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'data' => app(CustomRecordValues::class)->field(
                $organizationId,
                $id,
            ),
        ], 201);
    }

    public function updateField(
        Request $request,
        string $field,
    ): JsonResponse {
        $this->authorizeSettings();

        $organizationId = app(
            TenantContext::class,
        )->id();
        $record = app(CustomRecordValues::class)->tenantRow(
            'custom_field_definitions',
            (int) $field,
            $organizationId,
        );

        $data = app(CustomizationPayloads::class)->fieldData(
            $request,
            $organizationId,
            (int) $record->id,
        );

        DB::table(
            'custom_field_definitions',
        )
            ->where('id', $record->id)
            ->update([
                ...$data,
                'options' => json_encode(
                    $data['options'] ?? [],
                    JSON_THROW_ON_ERROR,
                ),
                'updated_at' => now(),
            ]);

        return response()->json([
            'data' => app(CustomRecordValues::class)->field(
                $organizationId,
                (int) $record->id,
            ),
        ]);
    }

    public function deleteField(
        Request $request,
        string $field,
    ): JsonResponse {
        $this->authorizeSettings();

        $organizationId = app(
            TenantContext::class,
        )->id();
        $record = app(CustomRecordValues::class)->tenantRow(
            'custom_field_definitions',
            (int) $field,
            $organizationId,
        );

        DB::table(
            'custom_field_definitions',
        )
            ->where('id', $record->id)
            ->update([
                'active' => false,
                'updated_at' => now(),
            ]);

        return response()->json([
            'data' => [
                'id' => $record->id,
                'active' => false,
            ],
        ]);
    }

    public function storeStatus(
        Request $request,
    ): JsonResponse {
        $this->authorizeSettings();

        $organizationId = app(
            TenantContext::class,
        )->id();
        $data = app(CustomizationPayloads::class)->statusData(
            $request,
            $organizationId,
        );

        $id = DB::table(
            'custom_status_definitions',
        )->insertGetId([
            'organization_id' => $organizationId,
            ...$data,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'data' => app(CustomRecordValues::class)->tenantRow(
                'custom_status_definitions',
                $id,
                $organizationId,
            ),
        ], 201);
    }

    public function updateStatus(
        Request $request,
        string $status,
    ): JsonResponse {
        $this->authorizeSettings();

        $organizationId = app(
            TenantContext::class,
        )->id();
        $record = app(CustomRecordValues::class)->tenantRow(
            'custom_status_definitions',
            (int) $status,
            $organizationId,
        );
        $data = app(CustomizationPayloads::class)->statusData(
            $request,
            $organizationId,
            (int) $record->id,
        );

        DB::table(
            'custom_status_definitions',
        )
            ->where('id', $record->id)
            ->update([
                ...$data,
                'updated_at' => now(),
            ]);

        return response()->json([
            'data' => app(CustomRecordValues::class)->tenantRow(
                'custom_status_definitions',
                (int) $record->id,
                $organizationId,
            ),
        ]);
    }

    public function deleteStatus(
        Request $request,
        string $status,
    ): JsonResponse {
        $this->authorizeSettings();

        $organizationId = app(
            TenantContext::class,
        )->id();
        $record = app(CustomRecordValues::class)->tenantRow(
            'custom_status_definitions',
            (int) $status,
            $organizationId,
        );

        DB::table(
            'custom_status_definitions',
        )
            ->where('id', $record->id)
            ->update([
                'active' => false,
                'updated_at' => now(),
            ]);

        return response()->json([
            'data' => [
                'id' => $record->id,
                'active' => false,
            ],
        ]);
    }

    public function storeApprovalRule(
        Request $request,
    ): JsonResponse {
        $this->authorizeSettings();

        $organizationId = app(
            TenantContext::class,
        )->id();
        $data = app(CustomizationPayloads::class)->approvalRuleData(
            $request,
        );

        $id = DB::table(
            'approval_rules',
        )->insertGetId([
            'organization_id' => $organizationId,
            ...$data,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'data' => app(CustomRecordValues::class)->tenantRow(
                'approval_rules',
                $id,
                $organizationId,
            ),
        ], 201);
    }

    public function updateApprovalRule(
        Request $request,
        string $rule,
    ): JsonResponse {
        $this->authorizeSettings();

        $organizationId = app(
            TenantContext::class,
        )->id();
        $record = app(CustomRecordValues::class)->tenantRow(
            'approval_rules',
            (int) $rule,
            $organizationId,
        );
        $data = app(CustomizationPayloads::class)->approvalRuleData(
            $request,
        );

        DB::table('approval_rules')
            ->where('id', $record->id)
            ->update([
                ...$data,
                'updated_at' => now(),
            ]);

        return response()->json([
            'data' => app(CustomRecordValues::class)->tenantRow(
                'approval_rules',
                (int) $record->id,
                $organizationId,
            ),
        ]);
    }

    public function deleteApprovalRule(
        Request $request,
        string $rule,
    ): JsonResponse {
        $this->authorizeSettings();

        $organizationId = app(
            TenantContext::class,
        )->id();
        $record = app(CustomRecordValues::class)->tenantRow(
            'approval_rules',
            (int) $rule,
            $organizationId,
        );

        DB::table('approval_rules')
            ->where('id', $record->id)
            ->update([
                'active' => false,
                'updated_at' => now(),
            ]);

        return response()->json([
            'data' => [
                'id' => $record->id,
                'active' => false,
            ],
        ]);
    }

    private function authorizeSettings(): void
    {
        $user = request()->user();

        abort_unless(
            $user
            && (
                WorkspaceFeaturePermissions::allows(
                    $user,
                    'workspace.customization.view',
                )
                || WorkspaceFeaturePermissions::allows(
                    $user,
                    'workspace.custom_fields.manage',
                )
                || WorkspaceFeaturePermissions::allows(
                    $user,
                    'workspace.custom_statuses.manage',
                )
                || WorkspaceFeaturePermissions::allows(
                    $user,
                    'workspace.approval_rules.manage',
                )
            ),
            403,
        );
    }
}
