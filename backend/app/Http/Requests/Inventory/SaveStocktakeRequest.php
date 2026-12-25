<?php

namespace App\Http\Requests\Inventory;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for StocktakeController::save.
 */
class SaveStocktakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('organization_id', app(TenantContext::class)->id())],
            'count_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
            'counts' => ['present', 'array', 'max:5000'],
            'counts.*.product_id' => ['required', 'integer', 'min:1'],
            'counts.*.warehouse_id' => ['required', 'integer', 'min:1'],
            'counts.*.counted' => ['nullable', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
        ];
    }
}
