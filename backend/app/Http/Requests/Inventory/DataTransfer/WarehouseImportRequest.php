<?php

namespace App\Http\Requests\Inventory\DataTransfer;

class WarehouseImportRequest extends WarehouseCreateRequest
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
