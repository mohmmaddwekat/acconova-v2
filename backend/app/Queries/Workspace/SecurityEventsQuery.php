<?php

namespace App\Queries\Workspace;

use Illuminate\Support\Facades\DB;

class SecurityEventsQuery
{
    /**
     * The latest 25 security events of the workspace; people who cannot manage members only see their own.
     *
     * @return list<array<string, mixed>>
     */
    public function recent(int $organizationId, int $userId, bool $canManageMembers): array
    {
        return DB::table('security_events')
            ->where('organization_id', $organizationId)
            ->when(! $canManageMembers, fn ($query) => $query->where(function ($own) use ($userId): void {
                $own->where('actor_user_id', $userId)->orWhere('target_user_id', $userId);
            }))
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn ($event): array => [
                'id' => (int) $event->id,
                'event' => (string) $event->event,
                'actor_user_id' => $event->actor_user_id ? (int) $event->actor_user_id : null,
                'target_user_id' => $event->target_user_id ? (int) $event->target_user_id : null,
                'ip_address' => $event->ip_address,
                'created_at' => $event->created_at,
            ])
            ->all();
    }
}
