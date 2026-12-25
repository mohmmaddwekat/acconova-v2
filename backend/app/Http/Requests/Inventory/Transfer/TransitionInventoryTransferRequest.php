<?php

namespace App\Http\Requests\Inventory\Transfer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Moving a transfer request along. Who may do each step is checked once the request is found.
 */
class TransitionInventoryTransferRequest extends FormRequest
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
        return ['action' => ['required', Rule::in(['approve', 'reject', 'ship', 'receive', 'cancel'])]];
    }
}
