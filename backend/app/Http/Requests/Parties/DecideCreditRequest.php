<?php

namespace App\Http\Requests\Parties;

use App\Services\Finance\FinanceAuthorization;

/**
 * Recording a credit decision also needs finance approval rights.
 */
class DecideCreditRequest extends CreditPartyRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && FinanceAuthorization::allows($this->user(), 'finance.approvals.review');
    }
}
