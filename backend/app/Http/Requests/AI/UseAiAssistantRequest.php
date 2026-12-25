<?php

namespace App\Http\Requests\AI;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Reading assistant conversations and tasks needs permission to use the assistant.
 */
class UseAiAssistantRequest extends FormRequest
{
    public function authorize(): bool
    {
        WorkspaceFeaturePermissions::authorize($this->user(), $this->permission());

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    protected function permission(): string
    {
        return 'ai.assistant.use';
    }
}
