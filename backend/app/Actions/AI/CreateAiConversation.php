<?php

namespace App\Actions\AI;

use App\Models\AiConversation;
use App\Models\User;

class CreateAiConversation
{
    /**
     * @param  array{title?: ?string, mode?: string}  $data
     */
    public function execute(User $user, array $data): AiConversation
    {
        return AiConversation::create([
            'user_id' => $user->id,
            'title' => $data['title'] ?? null,
            'mode' => $data['mode'] ?? 'chat',
            'last_message_at' => now(),
        ]);
    }
}
