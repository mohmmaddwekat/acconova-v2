<?php

namespace App\Http\Requests\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Models\StaffMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StaffAttendanceHistoryRequest extends FormRequest
{
    private ?StaffMember $member = null;

    public function authorize(): bool
    {
        $this->member = StaffMember::findOrFail($this->route('staff'));
        abort_unless(StaffController::canView($this->member), 403);

        return true;
    }

    public function member(): StaffMember
    {
        return $this->member;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['present', 'absent'])],
            'month' => ['nullable', 'date_format:Y-m'],
            'sort' => ['nullable', Rule::in(['desc', 'asc'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
