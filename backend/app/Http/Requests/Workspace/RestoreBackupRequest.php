<?php

namespace App\Http\Requests\Workspace;

class RestoreBackupRequest extends ManageBackupRequest
{
    protected bool $ownerOnly = true;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['nullable', 'string', 'size:40', 'regex:/^[A-Za-z0-9]+$/'],
            'run_id' => ['nullable', 'integer'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['string'],
            'confirm' => ['required', 'string'],
        ];
    }
}
