<?php

namespace App\Http\Requests\Workspace;

use Illuminate\Validation\Rule;

class SaveBackupJobRequest extends ManageBackupRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'run_type' => ['required', Rule::in(['manual', 'scheduler'])],
            'schedule_type' => ['required_if:run_type,scheduler', 'nullable', Rule::in(['daily', 'weekly', 'monthly'])],
            'day_of_week' => ['nullable', 'integer', 'between:0,6'],
            'day_of_month' => ['nullable', 'integer', 'between:1,31'],
            'hour' => ['nullable', 'integer', 'between:0,23'],
            'minute' => ['nullable', 'integer', 'between:0,59'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['string'],
            'keep_last' => ['nullable', 'integer', 'between:1,60'],
            'email_to' => ['nullable', 'email', 'max:190'],
            'email_only_errors' => ['sometimes', 'boolean'],
        ];
    }
}
