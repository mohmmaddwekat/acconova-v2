<?php

namespace App\Http\Requests\Finance\QuickEntry;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The day, range or list of days whose saved entries the history page shows.
 * What each entry type shows depends on the user's permissions, applied by QuickEntryHistoryQuery.
 */
class QuickEntryHistoryRequest extends FormRequest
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
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date', 'before_or_equal:today'],
            'days' => ['nullable', 'array', 'min:1', 'max:366'],
            'days.*' => ['date_format:Y-m-d', 'before_or_equal:today', 'distinct'],
            'unified' => ['nullable', 'boolean'],
            'type' => ['nullable', Rule::in(['sale', 'purchase', 'misc', 'receipt', 'payment', 'petty', 'prod', 'staff', 'attendance', 'partner', 'savings', 'tax', 'cheque_return'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
