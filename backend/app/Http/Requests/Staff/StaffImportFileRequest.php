<?php

namespace App\Http\Requests\Staff;

use App\Http\Controllers\Staff\StaffController;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The spreadsheet uploaded to preview a staff import.
 */
class StaffImportFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(StaffController::allowed('staff.import'), 403);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:20480', 'mimes:csv,txt,xls,xlsx']];
    }
}
