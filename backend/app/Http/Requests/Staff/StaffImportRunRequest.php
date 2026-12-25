<?php

namespace App\Http\Requests\Staff;

use App\Http\Controllers\Staff\StaffController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * One staff import run: the uploaded sheet, the column mapping and the row filters.
 */
class StaffImportRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(StaffController::allowed('staff.import'), 403);

        return true;
    }

    /**
     * Run the same authorization and rules for a request that was already resolved elsewhere (chunked commits).
     *
     * @return array<string, mixed>
     */
    public static function validatedFrom(Request $request): array
    {
        $run = static::createFrom($request);
        $run->setContainer(app());
        $run->setRedirector(app('redirect'));
        $run->validateResolved();

        return $run->validated();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'regex:/^[a-f0-9\-]+\.(csv|txt|xls|xlsx)$/i'],
            'sheet' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(['employees', 'attendance', 'payroll'])],
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:255'],
            'match_by' => ['nullable', Rule::in(['name', 'phone', 'email'])],
            'duplicate_strategy' => ['nullable', Rule::in(['skip', 'update'])],
            'create_departments' => ['nullable', 'boolean'],
            'filters' => ['nullable', 'array', 'max:20'],
            'filters.*.column' => ['required', 'string', 'max:255'],
            'filters.*.type' => ['required', Rule::in(['text', 'number', 'date'])],
            'filters.*.operator' => ['required', Rule::in([
                'equals', 'not_equals', 'contains', 'not_contains',
                'eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'between',
                'before', 'after',
            ])],
            'filters.*.value' => ['nullable', 'string', 'max:255'],
            'filters.*.value2' => ['nullable', 'string', 'max:255'],
        ];
    }
}
