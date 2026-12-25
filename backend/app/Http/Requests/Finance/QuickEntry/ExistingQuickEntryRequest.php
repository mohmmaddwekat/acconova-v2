<?php

namespace App\Http\Requests\Finance\QuickEntry;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Which day and party (or product / staff member) to look up already saved entries for.
 * Per-type permissions are checked by QuickEntryExistingQuery once the input is valid.
 */
class ExistingQuickEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['sale', 'purchase', 'misc', 'receipt', 'payment', 'petty', 'prod', 'staff', 'attendance', 'partner', 'savings', 'tax'])],
            'date' => ['required', 'date_format:Y-m-d'],
            'party_id' => ['nullable', 'integer', 'required_if:type,sale,purchase,receipt,payment'],
            'product_id' => ['nullable', 'integer', 'required_if:type,prod'],
            'staff_id' => ['nullable', 'integer', 'required_if:type,staff,attendance'],
            'category' => ['nullable', 'string', 'max:60'],
        ];
    }
}
