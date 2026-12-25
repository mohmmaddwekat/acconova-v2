<?php

namespace App\Http\Requests\Inventory\Transfer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexInventoryTransfersRequest extends FormRequest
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
        return ['status' => ['nullable', Rule::in(['requested', 'approved', 'shipped', 'received', 'rejected', 'cancelled', 'all'])]];
    }

    public function status(): string
    {
        return $this->validated('status') ?? 'all';
    }
}
