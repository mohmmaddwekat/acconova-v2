<?php

namespace App\Http\Requests\Parties;

/**
 * Changing the credit policy needs finance approval rights.
 */
class ReviewCreditRequest extends CreditRequest
{
    protected string $permission = 'finance.approvals.review';
}
