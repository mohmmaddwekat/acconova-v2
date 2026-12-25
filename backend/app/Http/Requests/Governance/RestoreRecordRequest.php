<?php

namespace App\Http\Requests\Governance;

use Illuminate\Validation\Rule;

/**
 * Restoring one deleted record; the type and id come from the route.
 */
class RestoreRecordRequest extends RestoreCenterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return ['type' => $this->route('type'), 'record' => $this->route('record')];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['party', 'product', 'warehouse'])],
            'record' => ['required', 'integer', 'min:1'],
        ];
    }
}
