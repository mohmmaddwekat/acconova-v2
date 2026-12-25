<?php

namespace App\Http\Requests\Workspace;

use App\Services\Notifications\ContractReminders;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for WorkspaceNotificationController::index.
 */
class IndexWorkspaceNotificationRequest extends FormRequest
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
        return ['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'unread' => ['sometimes', 'boolean'],
            'category' => ['nullable', Rule::in(['stock', 'payments', 'activity', 'messages', 'product', ContractReminders::CATEGORY])]];
    }
}
