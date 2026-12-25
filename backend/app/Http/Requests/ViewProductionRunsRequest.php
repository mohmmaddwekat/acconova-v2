<?php

namespace App\Http\Requests;

use App\Enums\OrganizationRole;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Every workspace role may read production history.
 */
class ViewProductionRunsRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(in_array(app(TenantContext::class)->role(), OrganizationRole::cases(), true), 403);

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
