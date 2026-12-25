<?php

namespace App\Http\Requests\AI;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Saved advisor reviews need the assistant, business data and advisor history permissions.
 */
class BusinessAdvisorHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        foreach (['ai.assistant.use', 'ai.business_data.use', 'ai.business_advisor.history'] as $permission) {
            WorkspaceFeaturePermissions::authorize($this->user(), $permission);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
