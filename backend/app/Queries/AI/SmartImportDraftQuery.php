<?php

namespace App\Queries\AI;

use App\Models\AiImportDraft;
use App\Models\User;
use App\Services\AI\Tools\SmartImportConfirmTool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class SmartImportDraftQuery
{
    /**
     * Return a conversation's latest import drafts with live commit progress.
     *
     * @return Collection<int, AiImportDraft>
     */
    public function forConversation(User $user, int $conversation): Collection
    {
        return AiImportDraft::query()
            ->where('user_id', $user->id)
            ->where('ai_conversation_id', $conversation)
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (AiImportDraft $draft): AiImportDraft => $this->withProgress($draft))
            ->values();
    }

    /**
     * Return a draft the user owns, or abort with 404.
     */
    public function ownedBy(User $user, int $draft): AiImportDraft
    {
        return AiImportDraft::query()->where('user_id', $user->id)->findOrFail($draft);
    }

    /**
     * Attach the live commit progress; the only place that reads the cache.
     */
    public function withProgress(AiImportDraft $draft): AiImportDraft
    {
        $progress = Cache::store('file')->get(
            SmartImportConfirmTool::progressKey((int) $draft->organization_id, (int) $draft->id),
        );

        $draft->setAttribute('processed', $progress['processed'] ?? 0);
        $draft->setAttribute('total', $progress['total'] ?? count((array) $draft->extracted_rows));

        return $draft;
    }
}
