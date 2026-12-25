<?php

namespace App\Http\Requests\Analytics;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for creating and updating dashboard KPI targets.
 */
class KpiTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'dashboard.targets.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'metric' => ['required', Rule::in(['sales_revenue', 'gross_profit', 'collections', 'new_customers'])],
            'period' => ['required', Rule::in(['monthly'])],
            'target_value' => ['required', 'numeric', 'gt:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The validated target, with `active` defaulting to true when omitted.
     *
     * @return array<string, mixed>
     */
    public function target(): array
    {
        return $this->validated() + ['active' => true];
    }
}
