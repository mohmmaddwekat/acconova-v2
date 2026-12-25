<?php

namespace App\Http\Requests\Reports;

/**
 * Cash-box review: reports.view plus finance.cash.view; the statement takes a date range and filters.
 */
class CashBoxReviewRequest extends ReportRangeRequest
{
    protected array $financePermissions = ['finance.cash.view'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'category' => ['nullable', 'string', 'max:48'],
            'method' => ['nullable', 'string', 'max:40'],
            'side' => ['nullable', 'in:incoming,outgoing'],
        ];
    }
}
