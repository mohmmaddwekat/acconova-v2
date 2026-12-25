<?php

namespace App\Http\Requests\Finance\Supplier;

class SupplierPlanOptionsRequest extends ViewSupplierPlanRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'scenario' => ['sometimes', 'in:confirmed_only,expected,late_collection'],
            'horizon_days' => ['sometimes', 'integer', 'between:7,90'],
            'delay_days' => ['sometimes', 'integer', 'between:1,120'],
            'currency' => ['sometimes', 'string', 'size:3'],
        ];
    }

    /**
     * @return array{scenario: string, horizonDays: int, delayDays: int, currency: ?string}
     */
    public function options(): array
    {
        $input = $this->validated();

        return [
            'scenario' => $input['scenario'] ?? 'expected',
            'horizonDays' => (int) ($input['horizon_days'] ?? 30),
            'delayDays' => (int) ($input['delay_days'] ?? 14),
            'currency' => $input['currency'] ?? null,
        ];
    }
}
