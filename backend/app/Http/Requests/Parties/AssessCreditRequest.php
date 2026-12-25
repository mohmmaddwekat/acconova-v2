<?php

namespace App\Http\Requests\Parties;

use Carbon\CarbonImmutable;

class AssessCreditRequest extends CreditPartyRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['as_of' => ['sometimes', 'date_format:Y-m-d']];
    }

    public function asOf(): ?CarbonImmutable
    {
        return $this->validated('as_of') ? CarbonImmutable::parse($this->validated('as_of')) : null;
    }
}
