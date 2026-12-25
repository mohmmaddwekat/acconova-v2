<?php

namespace App\Http\Requests\Reports;

use Illuminate\Validation\Rule;

class StudioApprovalRequest extends StudioRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'report_id' => ['required', 'integer'],
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
