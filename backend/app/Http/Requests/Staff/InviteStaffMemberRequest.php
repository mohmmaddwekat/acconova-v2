<?php

namespace App\Http\Requests\Staff;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteStaffMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(app(TenantContext::class)->role()->value === 'owner', 403);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['workspace_role_id' => ['nullable', 'integer', Rule::exists('workspace_roles', 'id')->where('organization_id', app(TenantContext::class)->id())]];
    }
}
