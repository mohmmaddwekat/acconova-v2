<?php

namespace App\Http\Requests\Finance\Allocation;

class PreviewAutoAllocationRequest extends IndexAutoAllocationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'movement_ids' => ['nullable', 'array', 'max:'.$this->maxMovements()],
            'movement_ids.*' => ['integer'],
            'kind' => ['nullable', 'in:sale,purchase'],
            'continue_newer' => ['nullable', 'boolean'],
        ];
    }

    protected function maxMovements(): int
    {
        return 10000;
    }
}
