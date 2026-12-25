<?php

namespace App\Http\Requests\Platform;

use App\Models\PlatformStaff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePlatformStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'department' => ['required', Rule::in(PlatformStaff::DEPARTMENTS)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'base_salary' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'currency' => ['required', 'string', 'size:3'],
            'starts_on' => ['nullable', 'date'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'commission_type' => ['required', Rule::in(PlatformStaff::COMMISSION_TYPES)],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'commission_fixed' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'commission_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Staff columns: money in minor units, the commission rate in basis points.
     *
     * @return array<string, mixed>
     */
    public function staff(): array
    {
        $data = $this->validated();

        return [
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'department' => $data['department'],
            'job_title' => $data['job_title'] ?? null,
            'base_salary_minor' => (int) round(((float) $data['base_salary']) * 100),
            'currency' => strtoupper($data['currency']),
            'starts_on' => $data['starts_on'] ?? null,
            'status' => $data['status'],
            'commission_type' => $data['commission_type'],
            'commission_rate_bp' => (int) round(((float) ($data['commission_rate'] ?? 0)) * 100),
            'commission_fixed_minor' => (int) round(((float) ($data['commission_fixed'] ?? 0)) * 100),
            'commission_months' => $data['commission_months'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }
}
