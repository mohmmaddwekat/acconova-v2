<?php

namespace App\Http\Requests\Workspace;

class UploadWorkspaceLogoRequest extends WorkspaceSettingsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=2048,max_height=2048'],
        ];
    }
}
