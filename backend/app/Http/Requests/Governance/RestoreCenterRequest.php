<?php

namespace App\Http\Requests\Governance;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The restore center: open to those who may view or execute restores.
 */
class RestoreCenterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && (
            WorkspaceFeaturePermissions::allows($user, 'audit.restore.view')
            || WorkspaceFeaturePermissions::allows($user, 'audit.restore.execute')
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
