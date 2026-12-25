<?php

namespace App\Http\Requests\Finance\Automation;

class SetRecurringInvoiceActiveRequest extends RecurringInvoiceRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['active' => ['required', 'boolean']];
    }
}
