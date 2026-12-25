<?php

namespace App\Http\Requests\Workspace;

use App\Services\Workspace\Conversations\ConversationMembers;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request about one member of one conversation (routes `conversation`, `member`): both the caller and the member
 * must belong to it, otherwise 404, before anything is validated.
 */
class ConversationMemberRequest extends FormRequest
{
    private ?object $conversation = null;

    public function authorize(): bool
    {
        $this->conversation = app(ConversationMembers::class)->resolve((int) $this->user()->id, (string) $this->route('conversation'), (string) $this->route('member'));

        return true;
    }

    public function conversation(): object
    {
        return $this->conversation;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
