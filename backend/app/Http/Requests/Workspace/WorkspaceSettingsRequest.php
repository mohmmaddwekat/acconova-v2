<?php

namespace App\Http\Requests\Workspace;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A workspace-settings write: the user needs a settings or logo permission before anything is validated.
 */
abstract class WorkspaceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        abort_unless(
            $user
            && (
                WorkspaceFeaturePermissions::allows($user, 'workspace.settings.view')
                || WorkspaceFeaturePermissions::allows($user, 'workspace.settings.manage')
                || WorkspaceFeaturePermissions::allows($user, 'workspace.logo.manage')
            ),
            403,
        );

        return true;
    }
}
