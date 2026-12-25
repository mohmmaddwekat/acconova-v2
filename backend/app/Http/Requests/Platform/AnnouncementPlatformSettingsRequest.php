<?php

namespace App\Http\Requests\Platform;

use App\Services\Platform\PlatformAnnouncement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for PlatformSettingsController::announcement.
 */
class AnnouncementPlatformSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'message_ar' => ['nullable', 'string', 'max:300'],
            'message_en' => ['nullable', 'string', 'max:300'],
            'level' => ['required', Rule::in(PlatformAnnouncement::LEVELS)],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
