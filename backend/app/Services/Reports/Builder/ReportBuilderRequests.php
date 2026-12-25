<?php

namespace App\Services\Reports\Builder;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validation of saved report definitions and executions, and how a saved report is presented.
 */
class ReportBuilderRequests
{
    /**
     * @return array<string, mixed>
     */
    public function validatedReport(
        Request $request,
    ): array {
        $data =
            $this->validatedExecution(
                $request,
            );

        $name = $request->validate([
            'name' => [
                'required',
                'string',
                'max:160',
            ],
            'shared' => [
                'nullable',
                'boolean',
            ],
        ]);

        return [
            ...$data,
            ...$name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedExecution(
        Request $request,
    ): array {
        $data = $request->validate([
            'dataset' => [
                'required',
                Rule::in(
                    array_keys(
                        app(ReportBuilderDatasets::class)->datasets(),
                    ),
                ),
            ],
            'columns' => [
                'required',
                'array',
                'min:1',
                'max:20',
            ],
            'columns.*' => [
                'required',
                'string',
                'max:80',
            ],
            'filters' => [
                'nullable',
                'array',
                'max:12',
            ],
            'filters.*.field' => [
                'required',
                'string',
                'max:80',
            ],
            'filters.*.operator' => [
                'required',
                Rule::in([
                    'eq',
                    'neq',
                    'contains',
                    'gte',
                    'lte',
                ]),
            ],
            'filters.*.value' => [
                'nullable',
                'string',
                'max:255',
            ],
            'group_by' => [
                'nullable',
                'string',
                'max:80',
            ],
            'sort_by' => [
                'nullable',
                'string',
                'max:80',
            ],
            'sort_direction' => [
                'nullable',
                Rule::in([
                    'asc',
                    'desc',
                ]),
            ],
        ]);

        $definition =
            app(ReportBuilderDatasets::class)->datasets()[
                $data['dataset']
            ];

        $allowed =
            array_keys(
                $definition[
                    'columns'
                ],
            );

        foreach (
            $data['columns'] as $column
        ) {
            if (
                ! in_array(
                    $column,
                    $allowed,
                    true,
                )
            ) {
                throw ValidationException::withMessages([
                    'columns' => [
                        'One or more selected columns are not available for this dataset.',
                    ],
                ]);
            }
        }

        foreach (
            $data['filters']
            ?? [] as $filter
        ) {
            if (
                ! in_array(
                    $filter['field'],
                    $allowed,
                    true,
                )
            ) {
                throw ValidationException::withMessages([
                    'filters' => [
                        'One or more filter fields are not available for this dataset.',
                    ],
                ]);
            }
        }

        foreach (
            [
                'group_by',
                'sort_by',
            ] as $key
        ) {
            if (
                ! empty(
                    $data[$key]
                )
                && ! in_array(
                    $data[$key],
                    $allowed,
                    true,
                )
            ) {
                throw ValidationException::withMessages([
                    $key => [
                        'The selected field is not available for this dataset.',
                    ],
                ]);
            }
        }

        if (
            ! empty(
                $data['group_by']
            )
            && ! in_array(
                $data['group_by'],
                $data['columns'],
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'group_by' => [
                    'Grouping field must also be selected as a report column.',
                ],
            ]);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentReport(
        object $row,
        ?int $userId = null,
    ): array {
        return [
            ...((array) $row),
            'can_edit' => $userId !== null
                && (int) $row->created_by
                    === $userId,
            'columns' => json_decode(
                $row->columns,
                true,
            )
                ?: [],
            'filters' => json_decode(
                $row->filters
                ?: '[]',
                true,
            )
                ?: [],
            'configuration' => isset($row->configuration)
                && $row->configuration
                    ? (
                        json_decode(
                            $row->configuration,
                            true,
                        )
                        ?: null
                    )
                    : null,
            'visualization' => isset($row->visualization)
                && $row->visualization
                    ? (
                        json_decode(
                            $row->visualization,
                            true,
                        )
                        ?: null
                    )
                    : null,
        ];
    }
}
