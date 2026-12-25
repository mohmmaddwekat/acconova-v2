<?php

namespace App\Http\Requests\AI;

use App\Services\AI\BusinessAdvisorSnapshot;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for the Business Advisor evidence and analysis endpoints.
 */
class BusinessAdvisorInputRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'ai.assistant.use')
            && WorkspaceFeaturePermissions::allows($this->user(), 'ai.business_data.use');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
            'focus' => ['required', Rule::in(BusinessAdvisorSnapshot::FOCUSES)],
            'goal' => ['nullable', 'string', 'max:1000'],
            'language' => ['nullable', 'in:ar,en'],
            'save_review' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            [$from, $to] = $this->period();

            if ($from->diffInDays($to) >= 365) {
                $validator->errors()->add('to', 'The review period cannot exceed 365 days.');
            }
        });
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function period(): array
    {
        return [
            CarbonImmutable::parse($this->input('from'))->startOfDay(),
            CarbonImmutable::parse($this->input('to'))->startOfDay(),
        ];
    }
}
