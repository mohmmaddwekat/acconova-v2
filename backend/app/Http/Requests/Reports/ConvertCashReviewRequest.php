<?php

namespace App\Http\Requests\Reports;

class ConvertCashReviewRequest extends ReportRequest
{
    protected array $financePermissions = ['finance.cash.view'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', 'in:cash,bank_transfer'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'confirmed' => ['required', 'accepted'],
            'acknowledge_similar' => ['sometimes', 'accepted'],
        ];
    }
}
