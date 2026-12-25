<?php

namespace App\Http\Requests\Workspace;

use App\Services\Collaboration\ConversationAdmins;
use Illuminate\Validation\Rule;

/**
 * One setting change on a conversation; the `action` decides which other fields are required.
 */
class UpdateConversationSettingsRequest extends ConversationRequest
{
    public const ACTIONS = ['name', 'avatar', 'theme', 'emoji', 'nickname', 'notifications', 'receipts', 'pin', 'report', 'leave'];

    public function authorize(): bool
    {
        parent::authorize();

        $row = $this->conversation();
        $isAdmin = app(ConversationAdmins::class)->contains($row, (int) $this->user()->id);
        $action = $this->input('action');

        if (in_array($action, ['name', 'avatar'], true)) {
            abort_unless($isAdmin, 403);
        }

        if ($action === 'report') {
            abort_unless($row->kind === 'group' && ! $isAdmin, 422);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ['action' => ['required', Rule::in(self::ACTIONS)]];

        return $rules + match ($this->input('action')) {
            'name' => ['name' => ['required', 'string', 'max:120']],
            'avatar' => ['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']],
            'theme' => ['value' => ['required', Rule::in(['green', 'blue', 'purple', 'rose', 'dark'])]],
            'emoji' => ['value' => ['required', Rule::in(['👍', '❤️', '😂', '🎉', '😮', '😢'])]],
            'nickname' => ['user_id' => ['required', 'integer'], 'nickname' => ['nullable', 'string', 'max:80']],
            'notifications' => ['muted' => ['required', 'boolean'], 'until' => ['nullable', 'date', 'after:now']],
            'receipts' => ['enabled' => ['required', 'boolean']],
            'pin' => ['message_id' => ['required', 'integer'], 'pinned' => ['required', 'boolean']],
            'report' => ['reason' => ['required', 'string', 'min:5', 'max:2000']],
            default => [],
        };
    }
}
