<?php

namespace App\Http\Requests\Finance\Funds;

use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\FundsWorkspace;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for partner and savings-group requests: cash view access to read,
 * receive and pay access to change anything.
 */
class FundsRequest extends FormRequest
{
    public function authorize(): bool
    {
        FinanceAuthorization::authorize($this->user(), 'finance.cash.view');

        return ! $this->changesFunds() || FundsWorkspace::canManage($this->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    protected function changesFunds(): bool
    {
        return true;
    }
}
