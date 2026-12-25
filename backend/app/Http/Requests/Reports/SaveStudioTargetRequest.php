<?php

namespace App\Http\Requests\Reports;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Validation\Rule;

class SaveStudioTargetRequest extends StudioRequest
{
    public function authorize(): bool
    {
        parent::authorize();
        abort_unless(WorkspaceFeaturePermissions::allows($this->user(), 'finance.sales.view'), 403);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dimension_type' => ['required', Rule::in(['employee'])],
            'dimension_id' => ['required', 'integer'],
            'metric' => ['required', Rule::in(['sales'])],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'target_value' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
        ];
    }
}
