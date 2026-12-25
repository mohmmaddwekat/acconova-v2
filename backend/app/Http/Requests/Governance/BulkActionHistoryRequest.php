<?php

namespace App\Http\Requests\Governance;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkActionHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'audit.bulk_actions.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entity_type' => ['nullable', Rule::in(['party', 'product'])],
            'action' => ['nullable', Rule::in(['bulk_archive', 'bulk_restore', 'bulk_edit'])],
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
