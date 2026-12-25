<?php

namespace App\Http\Requests\Inventory;

use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The inventory overview is open to anyone who may list warehouses.
 */
class InventoryOverviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Warehouse::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
