<?php

namespace App\Http\Requests\Workspace;

class SetConversationAdminRequest extends ConversationMemberRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['is_admin' => ['required', 'boolean']];
    }
}
