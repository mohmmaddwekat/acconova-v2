<?php

namespace App\Http\Requests\Finance\Funds;

use App\Services\Finance\FinanceAuthorization;
use Carbon\CarbonImmutable;

/**
 * The profit of a period, for sharing out among partners. Needs sales and purchases view access.
 */
class PartnerProfitRequest extends ViewFundsRequest
{
    public function authorize(): bool
    {
        parent::authorize();
        FinanceAuthorization::authorize($this->user(), 'finance.sales.view');
        FinanceAuthorization::authorize($this->user(), 'finance.purchases.view');

        return true;
    }

    protected function passedValidation(): void
    {
        abort_if(CarbonImmutable::parse($this->validated('from'))->diffInDays(CarbonImmutable::parse($this->validated('to'))) > 3660, 422);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
        ];
    }
}
