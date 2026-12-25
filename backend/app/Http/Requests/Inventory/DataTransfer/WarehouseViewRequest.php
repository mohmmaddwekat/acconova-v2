<?php

namespace App\Http\Requests\Inventory\DataTransfer;

use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Exporting warehouses is open to anyone who may list them.
 */
class WarehouseViewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAny', Warehouse::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
