<?php

namespace App\Http\Requests\Billing;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for billing actions that require permission to manage workspace
 * settings. Used directly by actions that take no input.
 */
class ManageBillingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'workspace.settings.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
