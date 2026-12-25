<?php

namespace App\Http\Requests\Finance\Cheque;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Marking a cheque as returned needs cash view and correct access.
 */
class ReturnChequeRequest extends FormRequest
{
    public function authorize(): bool
    {
        FinanceAuthorization::authorize($this->user(), 'finance.cash.view');
        FinanceAuthorization::authorize($this->user(), 'finance.cash.correct');

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'movement_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:1000'],
            'confirmed' => ['required', 'accepted'],
        ];
    }
}
