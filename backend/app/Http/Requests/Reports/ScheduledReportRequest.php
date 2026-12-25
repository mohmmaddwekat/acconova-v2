<?php

namespace App\Http\Requests\Reports;

use App\Queries\Reports\ScheduledReportsQuery;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Viewing scheduled reports needs reports.scheduled.view; changing or running them needs a manage permission.
 */
class ScheduledReportRequest extends FormRequest
{
    protected bool $manage = false;

    public function authorize(): bool
    {
        if ($this->manage) {
            abort_unless(ScheduledReportsQuery::canManage($this->user()), 403);
        } else {
            abort_unless(WorkspaceFeaturePermissions::allows($this->user(), 'reports.scheduled.view'), 403);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
