<?php

namespace App\Http\Requests\Finance;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The dated cash forecast needs cash and sales visibility.
 */
class CashFlowForecastRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.cash.view')
            && FinanceAuthorization::allows($this->user(), 'finance.sales.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'horizon_days' => ['sometimes', 'integer', 'between:7,180'],
            'delay_days' => ['sometimes', 'integer', 'between:0,120'],
            'currency' => ['sometimes', 'string', 'size:3'],
        ];
    }
}
