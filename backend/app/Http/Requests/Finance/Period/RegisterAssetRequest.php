<?php

namespace App\Http\Requests\Finance\Period;

use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class RegisterAssetRequest extends ManageAccountingPeriodRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:60', Rule::unique('fixed_assets')->where('organization_id', app(TenantContext::class)->id())],
            'name' => ['required', 'string', 'max:150'],
            'starts_on' => ['required', 'date_format:Y-m', 'after_or_equal:1900-01', 'before_or_equal:'.today()->format('Y-m')],
            'cost' => ['required', 'decimal:0,2', 'gt:0', 'max:999999999999'],
            'residual' => ['required', 'decimal:0,2', 'min:0', 'lt:cost'],
            'months' => ['required', 'integer', 'min:1', 'max:1200'],
        ];
    }
}
