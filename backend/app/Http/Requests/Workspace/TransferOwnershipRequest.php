<?php

namespace App\Http\Requests\Workspace;

use App\Enums\OrganizationRole;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Transfer the workspace to another member: the Owner alone, with their password and the exact workspace name.
 */
class TransferOwnershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(app(TenantContext::class)->role() === OrganizationRole::Owner, 403);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $organization = app(TenantContext::class)->organization();

        return [
            'target_membership_id' => [
                'required',
                'integer',

                Rule::exists(
                    'memberships',
                    'id',
                )->where(
                    'organization_id',
                    $organization->id,
                ),
            ],

            'previous_owner_role' => [
                'required',

                Rule::in([
                    OrganizationRole::Admin->value,
                    OrganizationRole::Manager->value,
                    OrganizationRole::Accountant->value,
                    OrganizationRole::Employee->value,
                ]),
            ],

            'previous_owner_workspace_role_id' => [
                'nullable',
                'integer',

                Rule::exists(
                    'workspace_roles',
                    'id',
                )->where(
                    'organization_id',
                    $organization->id,
                ),
            ],

            'current_password' => [
                'required',
                'current_password',
            ],

            'confirmation' => [
                'required',
                'string',

                Rule::in([
                    $organization->name,
                ]),
            ],
        ];
    }
}
