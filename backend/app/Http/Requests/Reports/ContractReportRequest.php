<?php

namespace App\Http\Requests\Reports;

class ContractReportRequest extends ContractReportPageRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'basis' => ['nullable', 'in:expiry,start,created,obligation_due,portfolio'],
            'status' => ['nullable', 'in:draft,active,completed,cancelled'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $data = $this->validated();

        return [...$data, 'basis' => $data['basis'] ?? 'expiry'];
    }
}
