<?php

namespace App\Http\Requests\Governance;

use App\Services\Governance\NotificationRuleOptions;
use Illuminate\Validation\Rule;

class SaveNotificationRuleRequest extends OwnedNotificationRuleRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', Rule::in(NotificationRuleOptions::CATEGORIES)],
            'kind' => ['nullable', 'string', 'max:80'],
            'field' => ['required', Rule::in(NotificationRuleOptions::FIELDS)],
            'operator' => ['required', Rule::in(NotificationRuleOptions::OPERATORS)],
            'threshold' => ['required', 'string', 'max:160'],
            'active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The validated rule; a rule that does not say otherwise is active.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->validated() + ['active' => true];
    }
}
