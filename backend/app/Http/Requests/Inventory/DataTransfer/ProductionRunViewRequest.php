<?php

namespace App\Http\Requests\Inventory\DataTransfer;

use App\Support\ProductionRunAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Exporting production runs needs permission to view them.
 */
class ProductionRunViewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ProductionRunAccess::canView($this->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
