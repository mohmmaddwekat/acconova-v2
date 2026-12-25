<?php

namespace App\Http\Requests\Workspace;

class InspectBackupRestoreRequest extends ManageBackupRequest
{
    protected bool $ownerOnly = true;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['nullable', 'file', 'max:'.config('backup.max_restore_upload_kb')],
            'run_id' => ['nullable', 'integer'],
        ];
    }
}
