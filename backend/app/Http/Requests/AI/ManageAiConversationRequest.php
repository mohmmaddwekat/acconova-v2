<?php

namespace App\Http\Requests\AI;

/**
 * Deleting a conversation needs the conversation management permission.
 */
class ManageAiConversationRequest extends UseAiAssistantRequest
{
    protected function permission(): string
    {
        return 'ai.conversations.manage';
    }
}
