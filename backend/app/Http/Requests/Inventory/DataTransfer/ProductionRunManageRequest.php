<?php

namespace App\Http\Requests\Inventory\DataTransfer;

use App\Support\ProductionRunAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The production run import template needs permission to manage runs.
 */
class ProductionRunManageRequest extends FormRequest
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
        return [];
    }
}
