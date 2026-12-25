<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ViewProductionHistoryRequest extends FormRequest
{
    private ?Product $resolvedProduct = null;

    public function authorize(): bool
    {
        $this->resolvedProduct = Product::withTrashed()->findOrFail($this->route('product'));
        Gate::authorize('view', $this->resolvedProduct);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1']];
    }

    public function product(): Product
    {
        return $this->resolvedProduct;
    }
}
