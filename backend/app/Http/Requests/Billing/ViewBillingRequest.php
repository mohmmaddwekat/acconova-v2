<?php

namespace App\Http\Requests\Billing;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Reading billing information needs permission to view workspace settings.
 */
class ViewBillingRequest extends FormRequest
{
    public function authorize(): bool
    {
        WorkspaceFeaturePermissions::authorize($this->user(), 'workspace.settings.view');

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
