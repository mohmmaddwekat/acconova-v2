<?php

namespace App\Http\Requests\AI;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for BusinessAdvisorController::createAction.
 */
class CreateBusinessAdvisorActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'ai.assistant.use')
            && WorkspaceFeaturePermissions::allows($this->user(), 'ai.business_data.use')
            && WorkspaceFeaturePermissions::allows($this->user(), 'ai.business_advisor.history');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'owner_role' => ['required', 'string', 'max:120'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'kpi' => ['required', 'string', 'max:400'],
        ];
    }
}
