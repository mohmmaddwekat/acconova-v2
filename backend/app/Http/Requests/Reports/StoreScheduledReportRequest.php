<?php

namespace App\Http\Requests\Reports;

use App\Queries\Reports\ScheduledReportsQuery;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class StoreScheduledReportRequest extends ScheduledReportRequest
{
    protected bool $manage = true;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'report_type' => ['required', Rule::in(['sales_summary', 'ar_aging', 'ap_aging', 'collections', 'budget_vs_actual'])],
            'cadence' => ['required', Rule::in(['daily', 'weekly', 'monthly'])],
            'run_hour' => ['required', 'integer', 'between:0,23'],
            'day_of_week' => ['nullable', 'integer', 'between:0,6', 'required_if:cadence,weekly'],
            'day_of_month' => ['nullable', 'integer', 'between:1,28', 'required_if:cadence,monthly'],
            'recipient_user_ids' => ['nullable', 'array', 'max:100'],
            'recipient_user_ids.*' => ['integer'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $ids = $this->input('recipient_user_ids');
            if (! $validator->errors()->has('recipient_user_ids') && ! empty($ids) && ! app(ScheduledReportsQuery::class)->allMembers($ids)) {
                $validator->errors()->add('recipient_user_ids', 'Every recipient must be a member of this workspace.');
            }
        }];
    }

    /**
     * @return array<string, mixed> the fields to store: weekly and monthly day fields only for their cadence
     */
    public function schedule(): array
    {
        $data = $this->validated();

        return [
            ...$data,
            'day_of_week' => $data['cadence'] === 'weekly' ? $data['day_of_week'] : null,
            'day_of_month' => $data['cadence'] === 'monthly' ? $data['day_of_month'] : null,
        ];
    }
}
