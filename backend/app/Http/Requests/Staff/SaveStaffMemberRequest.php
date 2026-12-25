<?php

namespace App\Http\Requests\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Models\StaffMember;
use App\Support\CompanyEmailDomains;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The staff profile fields accepted by create (no route staff) and update (route staff).
 */
class SaveStaffMemberRequest extends FormRequest
{
    private ?StaffMember $existing = null;

    public function authorize(): bool
    {
        if ($this->route('staff') === null) {
            abort_unless(StaffController::allowed('staff.manage') || StaffController::allowed('staff.team_manage'), 403);

            return true;
        }

        $this->existing = StaffMember::findOrFail($this->route('staff'));
        abort_unless(StaffController::canManage($this->existing), 403);

        return true;
    }

    protected function prepareForValidation(): void
    {
        $existing = $this->route('staff') === null ? null : StaffMember::find($this->route('staff'));

        $this->merge([
            'currency' => $existing?->currency
                ?? app(TenantContext::class)->organization()->preferences['currency']
                ?? 'ILS',
        ]);
    }

    /**
     * Lower-cased, trimmed validated data.
     *
     * @return array<string, mixed>
     */
    public function profile(): array
    {
        $data = $this->validated();

        if (array_key_exists('contact_email', $data)) {
            $data['contact_email'] = filled($data['contact_email']) ? strtolower(trim($data['contact_email'])) : null;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'job_title' => [
                'nullable',
                'string',
                'max:255',
            ],

            'phone' => [
                'nullable',
                'string',
                'max:50',
            ],

            'contact_email' => [
                'nullable',
                'email:rfc',
                'max:255',

                function (
                    string $attribute,
                    mixed $value,
                    \Closure $fail,
                ): void {
                    if (
                        filled($value)
                        && ! app(
                            CompanyEmailDomains::class,
                        )->allows(
                            (string) $value,
                        )
                    ) {
                        $fail(
                            'The email must use your company domain.',
                        );
                    }
                },
            ],

            'user_id' => [
                'nullable',
                'integer',

                Rule::exists(
                    'memberships',
                    'user_id',
                )->where(
                    'organization_id',
                    app(
                        TenantContext::class,
                    )->id(),
                ),

                Rule::unique(
                    'staff_members',
                    'user_id',
                )
                    ->where(
                        'organization_id',
                        app(
                            TenantContext::class,
                        )->id(),
                    )
                    ->ignore(
                        request()->route(
                            'staff',
                        ),
                    ),
            ],

            'department_id' => [
                'nullable',
                'integer',

                Rule::exists(
                    'departments',
                    'id',
                )->where(
                    'organization_id',
                    app(
                        TenantContext::class,
                    )->id(),
                ),
            ],

            'basis' => [
                'required',

                Rule::in([
                    'hour',
                    'day',
                    'month',
                    'piece',
                ]),
            ],

            'unit' => [
                'nullable',
                'string',
                'max:50',
            ],

            'rate' => [
                'required',
                'numeric',
                'min:0',
                'max:999999',
                'regex:/^\d+(\.\d{1,4})?$/',
            ],

            'monthly_allowance' => [
                'required',
                'numeric',
                'min:0',
                'max:999999',
                'regex:/^\d+(\.\d{1,4})?$/',
            ],

            'currency' => [
                'required',
                'regex:/^[A-Z]{3}$/',
            ],

            'started_on' => [
                'required',
                'date_format:Y-m-d',
            ],

            'active' => [
                'sometimes',
                'boolean',
            ],
        ];
    }
}
