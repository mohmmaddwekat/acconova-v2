<?php

namespace App\Http\Requests\Reports;

class ConfirmCashEndorsementRequest extends ReportRequest
{
    protected array $financePermissions = ['finance.cash.correct'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'receipt_id' => ['required', 'integer', 'min:1'],
            'payment_id' => ['required', 'integer', 'min:1'],
            'confirmed' => ['required', 'accepted'],
        ];
    }
}
