<?php

namespace App\Http\Requests\Workspace;

use App\Services\Workspace\Conversations\ConversationSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request about one conversation (route `conversation`) the caller belongs to; 404 otherwise.
 */
class ConversationRequest extends FormRequest
{
    private ?object $conversation = null;

    public function authorize(): bool
    {
        $this->conversation = app(ConversationSettings::class)->resolve((int) $this->user()->id, (string) $this->route('conversation'));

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
