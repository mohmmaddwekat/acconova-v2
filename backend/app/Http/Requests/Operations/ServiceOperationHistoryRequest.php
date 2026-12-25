<?php

namespace App\Http\Requests\Operations;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Service history of one catalog item, archived ones included. The item is found and checked before the paging input.
 */
class ServiceOperationHistoryRequest extends FormRequest
{
    private ?Product $catalogItem = null;

    public function authorize(): bool
    {
        $this->catalogItem = Product::withTrashed()->findOrFail($this->route('product'));
        Gate::authorize('view', $this->catalogItem);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function catalogItem(): Product
    {
        return $this->catalogItem;
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 25);
    }
}
