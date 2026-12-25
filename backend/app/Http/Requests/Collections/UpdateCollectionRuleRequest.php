<?php

namespace App\Http\Requests\Collections;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Changing alert rules needs sales management. The values are validated by
 * CollectionAlertService, which the chat tools share.
 */
class UpdateCollectionRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.sales.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function ruleInput(): array
    {
        return $this->only(['enabled', 'threshold_days', 'min_amount', 'repeat_after_days', 'approved_channels']);
    }
}
