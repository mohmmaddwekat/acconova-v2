<?php

namespace App\Http\Requests\Parties;

use App\Models\PartyAdjustment;
use Illuminate\Validation\Rule;

class StorePartyAdjustmentRequest extends PartyAdjustmentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'side' => ['nullable', Rule::in(['customer', 'supplier'])],
            'direction' => ['required', Rule::in([PartyAdjustment::DIRECTION_OWED_TO_US, PartyAdjustment::DIRECTION_WE_OWE])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'adjustment_date' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'financial_document_id' => ['nullable', 'integer'],
        ];
    }
}
