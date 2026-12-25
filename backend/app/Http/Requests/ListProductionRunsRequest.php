<?php

namespace App\Http\Requests;

class ListProductionRunsRequest extends ViewProductionRunsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'archived' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'in:occurred_on,run_number,status'],
            'direction' => ['sometimes', 'in:asc,desc'],
            'status' => ['sometimes', 'nullable', 'in:draft,posted,partially_reversed,reversed'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'integer', 'min:10', 'max:100'],
        ];
    }
}
