<?php

namespace App\Http\Requests;

use App\Enums\ProductType;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ViewProductionRecipeRequest extends FormRequest
{
    private ?Product $resolvedProduct = null;

    public function authorize(): bool
    {
        $this->resolvedProduct = Product::query()->where('type', ProductType::Product->value)->findOrFail($this->route('product'));
        Gate::authorize('view', $this->resolvedProduct);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function product(): Product
    {
        return $this->resolvedProduct;
    }
}
