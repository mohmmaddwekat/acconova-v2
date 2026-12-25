<?php

namespace App\Http\Requests\Reports;

use Carbon\CarbonImmutable;

/**
 * A report over optional from/to dates: the first defaults to the given day, the second to today.
 */
class ReportRangeRequest extends ReportRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(CarbonImmutable $defaultFrom): array
    {
        $data = $this->validated();

        return [
            CarbonImmutable::parse($data['from'] ?? $defaultFrom->toDateString())->startOfDay(),
            CarbonImmutable::parse($data['to'] ?? CarbonImmutable::today()->toDateString())->startOfDay(),
        ];
    }
}
