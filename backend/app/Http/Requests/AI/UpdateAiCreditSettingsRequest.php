<?php

namespace App\Http\Requests\AI;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for AiCreditSettingsController::update.
 */
class UpdateAiCreditSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'workspace.settings.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $minimum = max(100, (int) config('billing_growth.ai_credits.minimum_amount_minor', 500));
        $maximum = max($minimum, (int) config('billing_growth.ai_credits.maximum_amount_minor', 100000));

        return [
            'enabled' => ['required', 'boolean'],
            'threshold_tokens' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'amount_minor' => ['nullable', 'integer', 'min:'.$minimum, 'max:'.$maximum],
        ];
    }
}
