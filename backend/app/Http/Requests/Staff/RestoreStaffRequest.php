<?php

namespace App\Http\Requests\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Models\StaffMember;
use Illuminate\Foundation\Http\FormRequest;

class RestoreStaffRequest extends FormRequest
{
    private ?StaffMember $member = null;

    public function authorize(): bool
    {
        $this->member = StaffMember::onlyTrashed()->findOrFail($this->route('staff'));
        abort_unless(StaffController::canManage($this->member), 403);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function member(): StaffMember
    {
        return $this->member;
    }
}
