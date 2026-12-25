<?php

namespace App\Http\Requests\Reports;

use App\Queries\Reports\ScheduledReportsQuery;

class RunScheduledReportRequest extends ScheduledReportRequest
{
    protected bool $manage = true;

    private ?object $schedule = null;

    public function authorize(): bool
    {
        parent::authorize();
        $this->schedule = app(ScheduledReportsQuery::class)->find($this->route('schedule'));
        abort_unless($this->schedule, 404);

        return true;
    }

    public function schedule(): object
    {
        return $this->schedule;
    }
}
