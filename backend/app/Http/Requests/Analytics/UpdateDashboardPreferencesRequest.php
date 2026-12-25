<?php

namespace App\Http\Requests\Analytics;

use App\Queries\Analytics\DashboardPreferenceQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for saving the dashboard layout preferences.
 */
class UpdateDashboardPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'layout' => ['required', 'array', 'min:1', 'max:12'],
            'layout.*' => ['required', Rule::in(DashboardPreferenceQuery::DEFAULT_LAYOUT)],
            'exception_only' => ['required', 'boolean'],
        ];
    }
}
