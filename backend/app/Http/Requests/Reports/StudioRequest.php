<?php

namespace App\Http\Requests\Reports;

use App\Services\Reports\Studio\StudioReportRunner;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A Report Studio action: the viewer must be able to view reports.
 */
class StudioRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(app(StudioReportRunner::class)->canViewReports($this), 403);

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
