<?php

namespace App\Http\Requests\Finance\PaymentPlan;

use Illuminate\Validation\Rule;

class IndexPaymentPlansRequest extends ViewPaymentPlansRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'direction' => ['nullable', Rule::in(['incoming', 'outgoing'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
