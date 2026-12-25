<?php

namespace App\Http\Requests\Governance;

use App\Queries\Governance\NotificationRuleQuery;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Changing or deleting a notification rule: the rule must be the user's own, checked before anything else.
 */
class OwnedNotificationRuleRequest extends FormRequest
{
    private ?object $rule = null;

    public function authorize(): bool
    {
        if ($this->route('rule') !== null) {
            $this->rule = app(NotificationRuleQuery::class)->findOwned($this->user(), (int) $this->route('rule'));
        }

        return true;
    }

    /**
     * The rule being changed, or null when creating one.
     */
    public function rule(): ?object
    {
        return $this->rule;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
