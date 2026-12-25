<?php

namespace App\Http\Requests\Staff;

use App\Http\Controllers\Staff\StaffController;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A staff action that needs any one of the listed staff permissions.
 */
class StaffAccessRequest extends FormRequest
{
    /** @var list<string> */
    protected array $anyOf = [];

    public function authorize(): bool
    {
        abort_unless(collect($this->anyOf)->contains(fn (string $permission): bool => StaffController::allowed($permission)), 403);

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
