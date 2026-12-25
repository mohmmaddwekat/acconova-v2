<?php

namespace App\Http\Requests\Collections;

use App\Services\Finance\FinanceAuthorization;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Viewing the collections queue needs collections and sales visibility.
 */
class ViewCollectionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'operations.collections.view')
            && FinanceAuthorization::allows($this->user(), 'finance.sales.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
