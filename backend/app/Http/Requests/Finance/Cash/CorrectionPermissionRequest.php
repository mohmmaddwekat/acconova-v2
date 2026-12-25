<?php

namespace App\Http\Requests\Finance\Cash;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Reversing, correcting and changing cheque status need correction rights.
 */
abstract class CorrectionPermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.cash.correct');
    }
}
