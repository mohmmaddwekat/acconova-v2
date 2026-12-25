<?php

namespace App\Services\Workspace\Conversations;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Conversation inbox, people search, member lists and online presence.
 */
class ConversationDirectory
{
    /**
     * Serialize members with current presence information.
     */
    public function serializeMembers(
        int $conversationId,
    ): array {
        $members =
            DB::table(
                'workspace_conversation_members as cm',
            )
                ->join(
                    'users',
                    'users.id',
                    '=',
                    'cm.user_id',
                )
                ->join(
                    'memberships as membership',
                    function (
                        $join,
                    ): void {
                        $join
                            ->on(
                                'membership.user_id',
                                '=',
                                'cm.user_id',
                            )
                            ->where(
                                'membership.organization_id',
                                app(ConversationSetup::class)->organizationId(),
                            );
                    },
                )
                ->where(
                    'cm.conversation_id',
                    $conversationId,
                )
                ->orderBy(
                    'users.name',
                )
                ->get([
                    'users.id',
                    'users.name',
                    'cm.is_admin',
                ]);

        $creatorId = (int) DB::table('workspace_conversations')->where('id', $conversationId)->where('kind', 'group')->value('created_by');

        $presence =
            $this->presenceMap(
                $members
                    ->pluck(
                        'id',
                    )
                    ->map(
                        fn (
                            mixed $id,
                        ): int => (int) $id,
                    )
                    ->all(),
            );

        return $members
            ->map(
                function (
                    object $member,
                ) use (
                    $presence,
                    $creatorId,
                ): array {
                    $state =
                        $presence[
                            (int) $member
                                ->id
                        ]
                        ?? null;

                    return [
                        'id' => (int) $member
                            ->id,

                        'name' => $member
                            ->name,

                        'is_admin' => (bool) $member->is_admin || (int) $member->id === $creatorId,

                        'is_online' => (bool) (
                            $state[
                                'is_online'
                            ]
                            ?? false
                        ),

                        'last_seen_at' => $state[
                                'last_seen_at'
                            ]
                            ?? null,
                    ];
                },
            )
            ->values()
            ->all();
    }

    /**
     * Return last-seen state for a set of Organization users.
     */
    public function presenceMap(
        array $userIds,
    ): array {
        return app(ConversationInbox::class)->presenceMap($userIds);
    }

    /**
     * Return whether one Organization user has a recent heartbeat.
     */
    public function isUserOnline(
        int $organizationId,
        int $userId,
    ): bool {
        return app(ConversationInbox::class)->isUserOnline($organizationId, $userId);
    }

    /**
     * Resolve a conversation inside the active tenant and require membership.
     */
    /**
     * @return array{id: int, name: string, body: string, deleted: bool}|null
     */
    public function replyPreview(?object $parent): ?array
    {
        if ($parent === null) {
            return null;
        }

        $deleted = $parent->deleted_at !== null;

        return [
            'id' => (int) $parent->id,
            'name' => (string) $parent->name,
            'body' => $deleted ? '' : mb_strimwidth((string) $parent->body, 0, 140, '…'),
            'deleted' => $deleted,
        ];
    }

    /**
     * Return conversations visible to the authenticated Organization member.
     *
     * Normal inbox requests exclude conversations archived by this user only.
     * Archived requests return only that user's archived conversations.
     */
    public function index(
        Request $request,
    ): JsonResponse {
        return app(ConversationInbox::class)->index($request);
    }

    /**
     * Return Organization members available for direct messages or groups,
     * enriched with recent online-presence information.
     */
    public function people(
        Request $request,
    ): JsonResponse {
        return app(ConversationPeople::class)->people($request);
    }

    /**
     * Replace the member list for a managed group.
     */
    public function members(
        Request $request,
        string $conversation,
    ): JsonResponse {
        return app(ConversationPeople::class)->members($request, $conversation);
    }
}
