<?php

namespace App\Http\Requests\Finance\Cheque;

class CorrectReturnedChequeRequest extends ReturnChequeRequest
{
    /**
     * The movement comes from the route.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['movement_id']);

        return $rules;
    }
}
