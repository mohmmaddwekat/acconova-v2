<?php

namespace App\Http\Requests\Collections;

use App\Services\Workspace\WorkspaceFeaturePermissions;

/**
 * Recording contacts, snoozing or resolving also needs promise management.
 */
class ActOnCollectionsRequest extends ViewCollectionsRequest
{
    public function authorize(): bool
    {
        return parent::authorize()
            && WorkspaceFeaturePermissions::allows($this->user(), 'operations.promises.manage');
    }
}
