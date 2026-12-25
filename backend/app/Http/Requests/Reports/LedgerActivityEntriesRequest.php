<?php

namespace App\Http\Requests\Reports;

use App\Services\Reports\LedgerActivityReportService;
use Illuminate\Validation\Rule;

class LedgerActivityEntriesRequest extends LedgerActivityPageRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'account' => ['required', Rule::in(app(LedgerActivityReportService::class)->accounts())],
            'currency' => ['required', 'string', 'size:3'],
            'day' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
