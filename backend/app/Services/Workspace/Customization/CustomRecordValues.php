<?php

namespace App\Services\Workspace\Customization;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Staff\StaffController;
use App\Models\Party;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reads and updates custom field values and statuses on a record.
 */
class CustomRecordValues
{
    public function validateCustomValue(
        object $definition,
        ?string $value,
    ): void {
        if (
            $definition->required
            && (
                $value === null
                || trim($value) === ''
            )
        ) {
            throw ValidationException::withMessages([
                'values' => [
                    $definition->label
                    .' is required.',
                ],
            ]);
        }

        if (
            $value === null
            || trim($value) === ''
        ) {
            return;
        }

        if (
            $definition->field_type
            === 'number'
            && ! is_numeric($value)
        ) {
            throw ValidationException::withMessages([
                'values' => [
                    $definition->label
                    .' must be numeric.',
                ],
            ]);
        }

        if (
            $definition->field_type
            === 'date'
            && ! preg_match(
                '/^\d{4}-\d{2}-\d{2}$/',
                $value,
            )
        ) {
            throw ValidationException::withMessages([
                'values' => [
                    $definition->label
                    .' must be a date.',
                ],
            ]);
        }

        if (
            $definition->field_type
            === 'checkbox'
            && ! in_array(
                $value,
                ['0', '1'],
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'values' => [
                    $definition->label
                    .' must be checked or unchecked.',
                ],
            ]);
        }

        if (
            $definition->field_type
            === 'select'
        ) {
            $options = $definition->options
                ? json_decode(
                    $definition->options,
                    true,
                )
                : [];

            if (
                ! is_array($options)
                || ! in_array(
                    $value,
                    $options,
                    true,
                )
            ) {
                throw ValidationException::withMessages([
                    'values' => [
                        'Choose a valid option for '
                        .$definition->label
                        .'.',
                    ],
                ]);
            }
        }
    }

    /** @return array{id: int, can_edit: bool} */
    public function entity(
        Request $request,
        string $type,
        int $record,
        bool $mustEdit,
    ): array {
        $organizationId = app(
            TenantContext::class,
        )->id();

        if ($type === 'party') {
            $model = Party::query()
                ->findOrFail($record);

            abort_unless(
                $request->user()->can(
                    $mustEdit
                        ? 'update'
                        : 'view',
                    $model,
                ),
                403,
            );

            return [
                'id' => $model->id,
                'can_edit' => $request->user()->can(
                    'update',
                    $model,
                ),
            ];
        }

        if ($type === 'product') {
            $model = Product::query()
                ->findOrFail($record);

            abort_unless(
                $request->user()->can(
                    $mustEdit
                        ? 'update'
                        : 'view',
                    $model,
                ),
                403,
            );

            return [
                'id' => $model->id,
                'can_edit' => $request->user()->can(
                    'update',
                    $model,
                ),
            ];
        }

        if ($type === 'staff') {
            $row = DB::table(
                'staff_members',
            )
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->where('id', $record)
                ->first();

            abort_unless(
                $row
                && (
                    StaffController::allowed(
                        $mustEdit
                            ? 'staff.manage'
                            : 'staff.view',
                    )
                    || StaffController::allowed(
                        $mustEdit
                            ? 'staff.team_manage'
                            : 'staff.team_view',
                    )
                ),
                403,
            );

            return [
                'id' => (int) $row->id,
                'can_edit' => StaffController::allowed(
                    'staff.manage',
                )
                    || StaffController::allowed(
                        'staff.team_manage',
                    ),
            ];
        }

        $table = match ($type) {
            'task' => 'tasks',
            'project' => 'task_projects',
            default => null,
        };

        abort_unless($table, 404);

        $row = DB::table($table)
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where('id', $record)
            ->first();

        abort_unless(
            $row,
            404,
        );

        $role = app(
            TenantContext::class,
        )->role();

        $canEdit = in_array(
            $role,
            [
                OrganizationRole::Owner,
                OrganizationRole::Admin,
                OrganizationRole::Manager,
            ],
            true,
        );

        abort_unless(
            ! $mustEdit
            || $canEdit,
            403,
        );

        return [
            'id' => (int) $row->id,
            'can_edit' => $canEdit,
        ];
    }

    public function field(
        int $organizationId,
        int $id,
    ): array {
        $row = $this->tenantRow(
            'custom_field_definitions',
            $id,
            $organizationId,
        );

        return [
            ...((array) $row),
            'options' => $row->options
                ? json_decode(
                    $row->options,
                    true,
                )
                : [],
        ];
    }

    public function tenantRow(
        string $table,
        int $id,
        int $organizationId,
    ): object {
        $row = DB::table($table)
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where('id', $id)
            ->first();

        abort_unless($row, 404);

        return $row;
    }

    public function record(
        Request $request,
        string $type,
        string $record,
    ): JsonResponse {
        $entity = $this->entity(
            $request,
            $type,
            (int) $record,
            false,
        );

        $organizationId = app(
            TenantContext::class,
        )->id();

        $fields = DB::table(
            'custom_field_definitions',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'entity_type',
                $type,
            )
            ->where('active', true)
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
            ]);

        $values = DB::table(
            'custom_field_values',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'entity_type',
                $type,
            )
            ->where(
                'entity_id',
                $entity['id'],
            )
            ->pluck(
                'value',
                'custom_field_definition_id',
            );

        $statuses = DB::table(
            'custom_status_definitions',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'entity_type',
                $type,
            )
            ->where('active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $assignment = DB::table(
            'custom_status_assignments',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'entity_type',
                $type,
            )
            ->where(
                'entity_id',
                $entity['id'],
            )
            ->first();

        return response()->json([
            'fields' => $fields,
            'values' => $values,
            'statuses' => $statuses,
            'status_id' => $assignment
                    ? $assignment->custom_status_definition_id
                    : null,
            'can_edit' => $entity['can_edit'],
        ]);
    }

    public function updateRecord(
        Request $request,
        string $type,
        string $record,
    ): JsonResponse {
        $entity = $this->entity(
            $request,
            $type,
            (int) $record,
            true,
        );

        $organizationId = app(
            TenantContext::class,
        )->id();

        $data = $request->validate([
            'values' => [
                'nullable',
                'array',
            ],
            'values.*' => [
                'nullable',
                'string',
                'max:5000',
            ],
            'status_id' => [
                'nullable',
                'integer',
            ],
        ]);

        DB::transaction(
            function () use (
                $data,
                $type,
                $entity,
                $organizationId,
            ): void {
                $definitions = DB::table(
                    'custom_field_definitions',
                )
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->where(
                        'entity_type',
                        $type,
                    )
                    ->where('active', true)
                    ->get()
                    ->keyBy('id');

                foreach (
                    $data['values']
                    ?? [] as $definitionId => $value
                ) {
                    $definition =
                        $definitions->get(
                            (int) $definitionId,
                        );

                    if (! $definition) {
                        throw ValidationException::withMessages([
                            'values' => [
                                'One or more custom fields are not available for this record.',
                            ],
                        ]);
                    }

                    $this->validateCustomValue(
                        $definition,
                        $value,
                    );

                    DB::table(
                        'custom_field_values',
                    )->updateOrInsert([
                        'organization_id' => $organizationId,
                        'custom_field_definition_id' => (int) $definition->id,
                        'entity_type' => $type,
                        'entity_id' => $entity['id'],
                    ], [
                        'value' => $value === ''
                                ? null
                                : $value,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]);
                }

                if (
                    array_key_exists(
                        'status_id',
                        $data,
                    )
                ) {
                    if (
                        $data['status_id']
                        === null
                    ) {
                        DB::table(
                            'custom_status_assignments',
                        )
                            ->where(
                                'organization_id',
                                $organizationId,
                            )
                            ->where(
                                'entity_type',
                                $type,
                            )
                            ->where(
                                'entity_id',
                                $entity['id'],
                            )
                            ->delete();

                        return;
                    }

                    $status = DB::table(
                        'custom_status_definitions',
                    )
                        ->where(
                            'organization_id',
                            $organizationId,
                        )
                        ->where(
                            'entity_type',
                            $type,
                        )
                        ->where(
                            'id',
                            (int) $data['status_id'],
                        )
                        ->where(
                            'active',
                            true,
                        )
                        ->first();

                    if (! $status) {
                        throw ValidationException::withMessages([
                            'status_id' => [
                                'Choose an active status for this record type.',
                            ],
                        ]);
                    }

                    DB::table(
                        'custom_status_assignments',
                    )->updateOrInsert([
                        'organization_id' => $organizationId,
                        'entity_type' => $type,
                        'entity_id' => $entity['id'],
                    ], [
                        'custom_status_definition_id' => $status->id,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]);
                }
            },
            3,
        );

        return $this->record(
            $request,
            $type,
            (string) $entity['id'],
        );
    }
}
