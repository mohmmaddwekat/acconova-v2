<?php

namespace App\Http\Requests\Workspace;

use Illuminate\Validation\Rule;

class RestrictConversationMemberRequest extends ConversationMemberRequest
{
    public function authorize(): bool
    {
        parent::authorize();
        abort_if((int) $this->route('member') === (int) $this->user()->id, 422);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'scope' => ['required', Rule::in(['group', 'direct'])],
            'enabled' => ['required', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
