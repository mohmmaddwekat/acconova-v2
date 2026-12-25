<?php

namespace App\Http\Requests\AI;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for AiUsageController.
 */
class AiUsageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'ai.assistant.use');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['conversation' => ['sometimes', 'integer', 'min:1']];
    }
}
