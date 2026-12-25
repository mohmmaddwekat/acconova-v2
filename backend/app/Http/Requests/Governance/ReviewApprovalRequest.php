<?php

namespace App\Http\Requests\Governance;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Approving or rejecting an approval request needs finance approval review access.
 */
class ReviewApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless($this->user(), 403);
        FinanceAuthorization::authorize($this->user(), 'finance.approvals.review');

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['approved', 'rejected'])]];
    }
}
