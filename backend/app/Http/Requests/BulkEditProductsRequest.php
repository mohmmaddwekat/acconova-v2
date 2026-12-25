<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BulkEditProductsRequest extends FormRequest
{
    private const FIELDS = ['unit', 'unit_price', 'tax_rate'];

    public function authorize(): bool
    {
        Gate::authorize('viewAny', Product::class);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_ids' => ['required', 'array', 'min:1', 'max:100'],
            'product_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'changes' => ['required', 'array'],
            'changes.unit' => ['sometimes', 'required', 'string', 'max:50'],
            'changes.unit_price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'changes.tax_rate' => ['sometimes', 'required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->changes() === []) {
                $validator->errors()->add('changes', 'Choose at least one field to update.');
            }
        }];
    }

    /**
     * The allowed fields, trimmed.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        return collect($this->input('changes', []))
            ->only(self::FIELDS)
            ->map(fn ($value) => is_string($value) ? trim($value) : $value)
            ->all();
    }
}
