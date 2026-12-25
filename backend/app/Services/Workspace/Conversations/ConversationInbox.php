<?php

namespace App\Services\Workspace\Conversations;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The conversation inbox listing.
 */
class ConversationInbox
{
    /**
     * Return conversations visible to the authenticated Organization member.
     *
     * Normal inbox requests exclude conversations archived by this user only.
     * Archived requests return only that user's archived conversations.
     */
    public function index(
        Request $request,
    ): JsonResponse {
        app(ConversationMessageSender::class)->touchPresence(
            $request,
        );

        $data =
            $request->validate([
                'search' => [
                    'nullable',
                    'string',
                    'max:100',
                ],

                'limit' => [
                    'nullable',
                    'integer',
                    'min:1',
                    'max:50',
                ],

                'archived' => [
                    'nullable',
                    'boolean',
                ],
            ]);

        $userId =
            (int) $request
                ->user()
                ->id;

        $organizationId =
            app(ConversationSetup::class)->organizationId();

        $limit =
            (int) (
                $data[
                    'limit'
                ]
                ?? 50
            );

        $archived =
            (bool) (
                $data[
                    'archived'
                ]
                ?? false
            );

        $query =
            DB::table(
                'workspace_conversations as c',
            )
                ->join(
                    'workspace_conversation_members as me',
                    function (
                        $join,
                    ) use (
                        $userId,
                    ): void {
                        $join
                            ->on(
                                'me.conversation_id',
                                '=',
                                'c.id',
                            )
                            ->where(
                                'me.user_id',
                                $userId,
                            );
                    },
                )
                ->where(
                    'c.organization_id',
                    $organizationId,
                )
                ->when(
                    $archived,
                    fn (
                        $builder,
                    ) => $builder->whereNotNull(
                        'me.archived_at',
                    ),
                    fn (
                        $builder,
                    ) => $builder->whereNull(
                        'me.archived_at',
                    ),
                )
                ->select([
                    'c.*',
                    'me.last_read_id',
                    'me.archived_at',
                ]);

        if (
            ! empty(
                $data[
                    'search'
                ]
            )
        ) {
            $search =
                '%'
                .$data[
                    'search'
                ]
                .'%';

            $query->where(
                function (
                    $builder,
                ) use (
                    $search,
                    $userId,
                ): void {
                    $builder
                        ->where(
                            'c.name',
                            'like',
                            $search,
                        )
                        ->orWhereExists(
                            function (
                                $memberQuery,
                            ) use (
                                $search,
                                $userId,
                            ): void {
                                $memberQuery
                                    ->selectRaw(
                                        '1',
                                    )
                                    ->from(
                                        'workspace_conversation_members as scm',
                                    )
                                    ->join(
                                        'users as su',
                                        'su.id',
                                        '=',
                                        'scm.user_id',
                                    )
                                    ->whereColumn(
                                        'scm.conversation_id',
                                        'c.id',
                                    )
                                    ->where(
                                        'scm.user_id',
                                        '!=',
                                        $userId,
                                    )
                                    ->where(
                                        'su.name',
                                        'like',
                                        $search,
                                    );
                            },
                        );
                },
            );
        }

        $paginator =
            $query
                ->orderByDesc(
                    'c.updated_at',
                )
                ->paginate(
                    $limit,
                );

        $paginator->setCollection(
            $paginator
                ->getCollection()
                ->map(
                    function (
                        object $conversation,
                    ) use (
                        $userId,
                        $organizationId,
                    ): array {
                        $latest =
                            DB::table(
                                'workspace_messages as m',
                            )
                                ->join(
                                    'users as u',
                                    'u.id',
                                    '=',
                                    'm.user_id',
                                )
                                ->where(
                                    'm.conversation_id',
                                    $conversation
                                        ->id,
                                )
                                ->whereNotExists(
                                    function (
                                        $hidden,
                                    ) use (
                                        $userId,
                                    ): void {
                                        $hidden
                                            ->selectRaw(
                                                '1',
                                            )
                                            ->from(
                                                'workspace_message_user_hides as h',
                                            )
                                            ->whereColumn(
                                                'h.message_id',
                                                'm.id',
                                            )
                                            ->where(
                                                'h.user_id',
                                                $userId,
                                            );
                                    },
                                )
                                ->orderByDesc(
                                    'm.id',
                                )
                                ->first([
                                    'm.id',
                                    'm.user_id',
                                    'm.body',
                                    'm.created_at',
                                    'm.deleted_at',
                                    'u.name as sender_name',
                                ]);

                        $unreadCount =
                            DB::table(
                                'workspace_messages as m',
                            )
                                ->where(
                                    'm.conversation_id',
                                    $conversation
                                        ->id,
                                )
                                ->where(
                                    'm.id',
                                    '>',
                                    (int) $conversation
                                        ->last_read_id,
                                )
                                ->where(
                                    'm.user_id',
                                    '!=',
                                    $userId,
                                )
                                ->whereNull(
                                    'm.deleted_at',
                                )
                                ->whereNotExists(
                                    function (
                                        $hidden,
                                    ) use (
                                        $userId,
                                    ): void {
                                        $hidden
                                            ->selectRaw(
                                                '1',
                                            )
                                            ->from(
                                                'workspace_message_user_hides as h',
                                            )
                                            ->whereColumn(
                                                'h.message_id',
                                                'm.id',
                                            )
                                            ->where(
                                                'h.user_id',
                                                $userId,
                                            );
                                    },
                                )
                                ->count();

                        $latestHasAttachments =
                            $latest
                            && $latest
                                ->deleted_at === null
                            && DB::table(
                                'workspace_message_attachments',
                            )
                                ->where(
                                    'message_id',
                                    $latest
                                        ->id,
                                )
                                ->exists();

                        $participant =
                            app(ConversationSetup::class)->directParticipant(
                                $conversation,
                                $userId,
                            );

                        return [
                            'id' => (int) $conversation
                                ->id,

                            'organization_id' => (int) $conversation
                                ->organization_id,

                            'created_by' => (int) $conversation
                                ->created_by,
                            'avatar_url' => $conversation->avatar_path ? route('team-space.avatar', ['conversation' => $conversation->id, 'version' => strtotime($conversation->updated_at)]) : null,

                            'kind' => $conversation
                                ->kind,

                            'name' => $conversation
                                ->name,

                            'display_name' => $participant
                                ?->name
                                ?? (string) $conversation
                                    ->name,

                            'description' => $conversation
                                ->description,

                            'is_private' => true,

                            'created_at' => $conversation
                                ->created_at,

                            'updated_at' => $conversation
                                ->updated_at,

                            'archived_at' => $conversation
                                ->archived_at,

                            'is_archived' => $conversation
                                ->archived_at !==
                                null,

                            'unread_count' => $unreadCount,

                            'latest_message_id' => $latest
                                ?->id,

                            'latest_preview' => $latest
                                    ? (
                                        $latest
                                            ->deleted_at
                                            ? ''
                                            : Str::limit(
                                                $latest
                                                    ->body,
                                                120,
                                                '…',
                                            )
                                    )
                                    : null,

                            'latest_sender_name' => $latest
                                ?->sender_name,

                            'latest_at' => $latest
                                ?->created_at,

                            'latest_has_attachments' => (bool) $latestHasAttachments,

                            'participant_user_id' => $participant
                                ?->id,

                            'is_online' => $participant
                                    ? $this->isUserOnline(
                                        $organizationId,
                                        (int) $participant
                                            ->id,
                                    )
                                    : false,
                        ];
                    },
                ),
        );

        $unreadTotal =
            DB::table(
                'workspace_conversation_members as me',
            )
                ->join(
                    'workspace_conversations as c',
                    'c.id',
                    '=',
                    'me.conversation_id',
                )
                ->join(
                    'workspace_messages as m',
                    'm.conversation_id',
                    '=',
                    'c.id',
                )
                ->where(
                    'c.organization_id',
                    $organizationId,
                )
                ->where(
                    'me.user_id',
                    $userId,
                )
                ->whereNull(
                    'me.archived_at',
                )
                ->whereColumn(
                    'm.id',
                    '>',
                    'me.last_read_id',
                )
                ->where(
                    'm.user_id',
                    '!=',
                    $userId,
                )
                ->whereNull(
                    'm.deleted_at',
                )
                ->whereNotExists(
                    function (
                        $hidden,
                    ) use (
                        $userId,
                    ): void {
                        $hidden
                            ->selectRaw(
                                '1',
                            )
                            ->from(
                                'workspace_message_user_hides as h',
                            )
                            ->whereColumn(
                                'h.message_id',
                                'm.id',
                            )
                            ->where(
                                'h.user_id',
                                $userId,
                            );
                    },
                )
                ->count();

        return response()->json([
            'data' => $paginator,

            'unread_total' => $unreadTotal,

            'can_create_group' => app(ConversationSetup::class)->canManageGroups(),
        ]);
    }

    /**
     * Return whether one Organization user has a recent heartbeat.
     */
    public function isUserOnline(
        int $organizationId,
        int $userId,
    ): bool {
        return DB::table(
            'workspace_user_presence',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'user_id',
                $userId,
            )
            ->where(
                'last_seen_at',
                '>=',
                now()->subSeconds(
                    45,
                ),
            )
            ->exists();
    }

    /**
     * Return last-seen state for a set of Organization users.
     */
    public function presenceMap(
        array $userIds,
    ): array {
        if (
            $userIds ===
            []
        ) {
            return [];
        }

        $onlineSince =
            now()->subSeconds(
                45,
            );

        return DB::table(
            'workspace_user_presence',
        )
            ->where(
                'organization_id',
                app(ConversationSetup::class)->organizationId(),
            )
            ->whereIn(
                'user_id',
                $userIds,
            )
            ->get([
                'user_id',
                'last_seen_at',
            ])
            ->mapWithKeys(
                function (
                    object $presence,
                ) use (
                    $onlineSince,
                ): array {
                    return [
                        (int) $presence
                            ->user_id => [
                                'last_seen_at' => $presence
                                    ->last_seen_at,

                                'is_online' => $presence
                                    ->last_seen_at >=
                                    $onlineSince->format(
                                        'Y-m-d H:i:s',
                                    ),
                            ],
                    ];
                },
            )
            ->all();
    }
}
