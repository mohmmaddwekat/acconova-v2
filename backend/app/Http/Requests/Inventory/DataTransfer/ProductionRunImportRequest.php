<?php

namespace App\Http\Requests\Inventory\DataTransfer;

class ProductionRunImportRequest extends ProductionRunManageRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'duplicate_mode' => ['sometimes', 'in:skip,update'],
        ];
    }
}
