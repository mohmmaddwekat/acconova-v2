<?php

namespace App\Http\Requests\AI;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for AiAssistantController::message.
 */
class SendAiMessageRequest extends FormRequest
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
        return [
            'message' => ['nullable', 'string', 'max:12000', 'required_without_all:image.data_url,import_file.data_url'],
            'image' => ['nullable', 'array'],
            'image.data_url' => ['nullable', 'string', 'max:1500000'],
            'image.name' => ['nullable', 'string', 'max:120'],
            'image.mime' => ['nullable', 'string', 'in:image/jpeg,image/png,image/webp'],
            'import_file' => ['nullable', 'array'],
            'import_file.data_url' => ['nullable', 'string', 'max:1500000'],
            'import_file.name' => ['nullable', 'string', 'max:120'],
            'import_file.mime' => [
                'nullable',
                'string',
                'in:text/csv,application/csv,text/plain,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/json,image/jpeg,image/png,image/webp,application/pdf',
            ],
            'page_context' => ['nullable', 'array'],
            'page_context.url' => ['nullable', 'string', 'max:500'],
            'page_context.title' => ['nullable', 'string', 'max:200'],
            'page_context.section' => ['nullable', 'string', 'max:100'],
            'page_context.entity_type' => ['nullable', 'string', 'max:100'],
            'page_context.entity_id' => ['nullable', 'string', 'max:100'],
            'page_context.headings' => ['nullable', 'array', 'max:8'],
            'page_context.headings.*' => ['string', 'max:160'],
            'page_context.visible_text' => ['nullable', 'string', 'max:6000'],
        ];
    }
}
