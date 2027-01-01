<?php

namespace App\Http\Requests\Finance\Period;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Viewing the accounting periods needs report access.
 */
class AccountingPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'reports.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
