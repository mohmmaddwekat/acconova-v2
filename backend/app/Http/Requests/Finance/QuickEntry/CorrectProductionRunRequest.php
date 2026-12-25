<?php

namespace App\Http\Requests\Finance\QuickEntry;

use App\Support\ProductionRunAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Replace a posted production run: the new outputs and materials plus why it is corrected.
 */
class CorrectProductionRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ProductionRunAccess::canManage($this->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1900'],
            'outputs' => ['required', 'array', 'min:1', 'max:100'],
            'outputs.*.product_id' => ['distinct', 'required', 'integer', 'min:1'],
            'outputs.*.warehouse_id' => ['required', 'integer', 'min:1'],
            'outputs.*.quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
            'outputs.*.recipe_id' => ['nullable', 'integer', 'min:1'],
            'outputs.*.selections' => ['sometimes', 'array', 'max:50'],
            'outputs.*.selections.*' => ['integer', 'min:1'],
            'outputs.*.materials' => ['required', 'array', 'min:1', 'max:100'],
            'outputs.*.materials.*.raw_material_id' => ['required', 'integer', 'min:1'],
            'outputs.*.materials.*.warehouse_id' => ['required', 'integer', 'min:1'],
            'outputs.*.materials.*.actual_quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
            'outputs.*.materials.*.note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
