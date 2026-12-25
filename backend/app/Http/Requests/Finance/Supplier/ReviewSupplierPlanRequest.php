<?php

namespace App\Http\Requests\Finance\Supplier;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Approving a plan or changing the planning rules needs finance approval rights.
 */
class ReviewSupplierPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.approvals.review');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
