<?php

namespace App\Http\Requests\AI;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for BusinessAdvisorController::updateAction.
 */
class UpdateBusinessAdvisorActionRequest extends FormRequest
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
            'status' => ['required', Rule::in(['planned', 'in_progress', 'done', 'dismissed'])],
            'progress_note' => ['nullable', 'required_if:status,done,dismissed', 'string', 'max:1000'],
        ];
    }
}
