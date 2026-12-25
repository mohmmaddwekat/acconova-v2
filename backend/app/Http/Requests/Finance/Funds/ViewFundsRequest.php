<?php

namespace App\Http\Requests\Finance\Funds;

class ViewFundsRequest extends FundsRequest
{
    protected function changesFunds(): bool
    {
        return false;
    }
}
