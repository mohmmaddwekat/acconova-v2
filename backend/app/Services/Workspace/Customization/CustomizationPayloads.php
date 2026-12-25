<?php

namespace App\Services\Workspace\Customization;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Serializes custom fields, statuses and approval rules for the settings screens.
 */
class CustomizationPayloads
{
    /** @return array<string, mixed> */
    public function fieldData(
        Request $request,
        int $organizationId,
        ?int $ignoreId = null,
    ): array {
        $data = $request->validate([
            'entity_type' => [
                'required',
                Rule::in([
                    'party',
                    'product',
                    'staff',
                    'task',
                    'project',
                ]),
            ],
            'key' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z][a-z0-9_]*$/',
            ],
            'label' => [
                'required',
                'string',
                'max:160',
            ],
            'field_type' => [
                'required',
                Rule::in([
                    'text',
                    'number',
                    'date',
                    'select',
                    'checkbox',
                ]),
            ],
            'options' => [
                'nullable',
                'array',
                'max:50',
            ],
            'options.*' => [
                'string',
                'max:160',
            ],
            'required' => [
                'nullable',
                'boolean',
            ],
            'active' => [
                'nullable',
                'boolean',
            ],
            'position' => [
                'nullable',
                'integer',
                'between:0,1000',
            ],
        ]);

        $exists = DB::table(
            'custom_field_definitions',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'entity_type',
                $data['entity_type'],
            )
            ->where(
                'key',
                $data['key'],
            )
            ->when(
                $ignoreId,
                fn ($query) => $query->where(
                    'id',
                    '!=',
                    $ignoreId,
                ),
            )
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'key' => [
                    'This custom field key is already used for the selected record type.',
                ],
            ]);
        }

        if (
            $data['field_type']
            === 'select'
            && empty(
                $data['options']
            )
        ) {
            throw ValidationException::withMessages([
                'options' => [
                    'Select fields require at least one option.',
                ],
            ]);
        }

        return [
            ...$data,
            'options' => array_values(
                $data['options']
                ?? [],
            ),
            'required' => (bool) (
                $data['required']
                ?? false
            ),
            'active' => (bool) (
                $data['active']
                ?? true
            ),
            'position' => (int) (
                $data['position']
                ?? 0
            ),
        ];
    }

    /** @return array<string, mixed> */
    public function statusData(
        Request $request,
        int $organizationId,
        ?int $ignoreId = null,
    ): array {
        $data = $request->validate([
            'entity_type' => [
                'required',
                Rule::in([
                    'party',
                    'product',
                    'staff',
                    'task',
                    'project',
                ]),
            ],
            'key' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z][a-z0-9_]*$/',
            ],
            'label' => [
                'required',
                'string',
                'max:160',
            ],
            'color' => [
                'nullable',
                'string',
                'max:32',
            ],
            'is_closed' => [
                'nullable',
                'boolean',
            ],
            'active' => [
                'nullable',
                'boolean',
            ],
            'position' => [
                'nullable',
                'integer',
                'between:0,1000',
            ],
        ]);

        $exists = DB::table(
            'custom_status_definitions',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'entity_type',
                $data['entity_type'],
            )
            ->where(
                'key',
                $data['key'],
            )
            ->when(
                $ignoreId,
                fn ($query) => $query->where(
                    'id',
                    '!=',
                    $ignoreId,
                ),
            )
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'key' => [
                    'This status key is already used for the selected record type.',
                ],
            ]);
        }

        return [
            ...$data,
            'is_closed' => (bool) (
                $data['is_closed']
                ?? false
            ),
            'active' => (bool) (
                $data['active']
                ?? true
            ),
            'position' => (int) (
                $data['position']
                ?? 0
            ),
        ];
    }

    /** @return array<string, mixed> */
    public function approvalRuleData(
        Request $request,
    ): array {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:160',
            ],
            'subject_type' => [
                'required',
                Rule::in([
                    'financial_document',
                    'cash_movement',
                ]),
            ],
            'condition_field' => [
                'required',
                Rule::in([
                    'total',
                    'discount_percent',
                    'amount',
                    'method',
                ]),
            ],
            'operator' => [
                'required',
                Rule::in([
                    'gte',
                    'gt',
                    'lte',
                    'lt',
                    'eq',
                ]),
            ],
            'threshold' => [
                'required',
                'string',
                'max:255',
            ],
            'required_approvals' => [
                'required',
                'integer',
                'between:1,5',
            ],
            'active' => [
                'nullable',
                'boolean',
            ],
            'priority' => [
                'nullable',
                'integer',
                'between:1,1000',
            ],
        ]) + [
            'active' => true,
            'priority' => 100,
        ];

        $allowedFields =
            $data['subject_type']
            === 'financial_document'
                ? [
                    'total',
                    'discount_percent',
                ]
                : [
                    'amount',
                    'method',
                ];

        if (
            ! in_array(
                $data['condition_field'],
                $allowedFields,
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'condition_field' => [
                    'The selected field is not available for this approval subject.',
                ],
            ]);
        }

        if (
            $data['condition_field']
            === 'method'
            && $data['operator']
                !== 'eq'
        ) {
            throw ValidationException::withMessages([
                'operator' => [
                    'Payment method rules support the equals operator only.',
                ],
            ]);
        }

        if (
            $data['condition_field']
            !== 'method'
            && ! is_numeric(
                $data['threshold'],
            )
        ) {
            throw ValidationException::withMessages([
                'threshold' => [
                    'This approval rule requires a numeric threshold.',
                ],
            ]);
        }

        return $data;
    }
}
