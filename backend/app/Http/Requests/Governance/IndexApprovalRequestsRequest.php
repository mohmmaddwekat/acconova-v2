<?php

namespace App\Http\Requests\Governance;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Listing approval requests: anyone who can review approvals or see sales, purchases or cash.
 */
class IndexApprovalRequestsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && (
            FinanceAuthorization::allows($user, 'finance.approvals.review')
            || FinanceAuthorization::allows($user, 'finance.sales.view')
            || FinanceAuthorization::allows($user, 'finance.purchases.view')
            || FinanceAuthorization::allows($user, 'finance.cash.view')
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'all'])]];
    }

    public function status(): string
    {
        return $this->validated('status') ?? 'pending';
    }
}
