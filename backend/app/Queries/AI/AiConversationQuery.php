<?php

namespace App\Queries\AI;

use App\Models\AiConversation;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class AiConversationQuery
{
    /**
     * Return a conversation the user owns, or abort with 404.
     */
    public function ownedBy(User $user, int $conversation): AiConversation
    {
        $record = AiConversation::query()->findOrFail($conversation);
        abort_unless((int) $record->user_id === (int) $user->id, 404);

        return $record;
    }

    public function paginateFor(User $user): LengthAwarePaginator
    {
        return AiConversation::query()
            ->where('user_id', $user->id)
            ->latest('last_message_at')
            ->latest('id')
            ->paginate(30);
    }

    /**
     * Task list shown with a conversation; only work-mode conversations have one.
     *
     * @return list<array<string, mixed>>
     */
    public function tasksShownWith(AiConversation $conversation): array
    {
        return $conversation->mode === 'work' ? $this->tasks($conversation) : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function tasks(AiConversation $conversation): array
    {
        return $conversation->workTasks()->get()
            ->map(fn ($task): array => ['id' => $task->id, 'position' => $task->position, 'title' => $task->title, 'status' => $task->status, 'note' => $task->note])
            ->values()
            ->all();
    }
}
