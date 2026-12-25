<?php

namespace App\Http\Requests\Reports;

class SaveStudioConfigurationRequest extends StudioRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['report_id' => ['required', 'integer'], 'configuration' => ['required', 'array']];
    }
}
