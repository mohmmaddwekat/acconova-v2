<?php

namespace App\Http\Requests\Parties;

class SavePartyPriceRequest extends ManagePartyPriceRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer'],
            'unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
