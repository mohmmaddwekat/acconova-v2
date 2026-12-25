<?php

namespace App\Http\Requests\Inventory\DataTransfer;

use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Downloading the warehouse import template needs permission to create warehouses.
 */
class WarehouseCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', Warehouse::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
