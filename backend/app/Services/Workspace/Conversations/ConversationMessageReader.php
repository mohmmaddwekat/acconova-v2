<?php

namespace App\Services\Workspace\Conversations;

use App\Services\Collaboration\ConversationAdmins;
use App\Services\Collaboration\MessageRestrictions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Loads a conversation's messages, members, reactions and attachments, and marks it read.
 */
class ConversationMessageReader
{
    /**
     * Serve one attachment only after conversation membership authorization.
     */
    public function attachmentResponse(
        object $conversation,
        int $attachmentId,
    ): BinaryFileResponse|StreamedResponse {
        $attachment =
            DB::table(
                'workspace_message_attachments as a',
            )
                ->join(
                    'workspace_messages as m',
                    'm.id',
                    '=',
                    'a.message_id',
                )
                ->where(
                    'a.organization_id',
                    app(ConversationSetup::class)->organizationId(),
                )
                ->where(
                    'a.conversation_id',
                    $conversation
                        ->id,
                )
                ->where(
                    'a.id',
                    $attachmentId,
                )
                ->whereNull(
                    'm.deleted_at',
                )
                ->first([
                    'a.*',
                ]);

        abort_unless(
            $attachment,
            404,
        );

        $storage =
            Storage::disk(
                $attachment
                    ->disk,
            );

        abort_unless(
            $storage->exists(
                $attachment
                    ->path,
            ),
            404,
        );

        $headers = [
            'Content-Type' => $attachment
                ->mime_type,

            'Content-Disposition' => 'inline; filename*=UTF-8\'\''
                .rawurlencode(
                    $attachment
                        ->original_name,
                ),

            'Cache-Control' => 'private, max-age=3600',

            'X-Content-Type-Options' => 'nosniff',
        ];

        try {
            $absolutePath =
                $storage->path(
                    $attachment
                        ->path,
                );

            if (
                is_file(
                    $absolutePath,
                )
            ) {
                return response()->file(
                    $absolutePath,
                    $headers,
                );
            }
        } catch (
            Throwable
        ) {
            /*
             * Remote object storage does not necessarily expose a local path.
             */
        }

        $stream =
            $storage->readStream(
                $attachment
                    ->path,
            );

        abort_unless(
            is_resource(
                $stream,
            ),
            404,
        );

        $headers[
            'Content-Length'
        ] =
            (string) $attachment
                ->size;

        return response()->stream(
            static function () use (
                $stream,
            ): void {
                fpassthru(
                    $stream,
                );

                fclose(
                    $stream,
                );
            },
            200,
            $headers,
        );
    }

    /**
     * Return messages, members, reactions, and attachment metadata.
     *
     * Opening the newest page marks the conversation as read for this user.
     */
    public function messages(
        Request $request,
        string $conversation,
    ): JsonResponse|BinaryFileResponse|StreamedResponse {
        app(ConversationMessageSender::class)->touchPresence(
            $request,
        );

        $row =
            app(ConversationSetup::class)->conversation(
                $request,
                $conversation,
            );

        if (
            $request->filled(
                'attachment',
            )
        ) {
            $validated =
                $request->validate([
                    'attachment' => [
                        'required',
                        'integer',
                        'min:1',
                    ],
                ]);

            return $this->attachmentResponse(
                $row,
                (int) $validated[
                    'attachment'
                ],
            );
        }

        $data =
            $request->validate([
                'mark_read' => ['sometimes', 'boolean'],
                'before' => [
                    'nullable',
                    'integer',
                    'min:1',
                ],
            ]);

        $userId =
            (int) $request
                ->user()
                ->id;

        $query =
            DB::table(
                'workspace_messages as m',
            )
                ->join(
                    'users',
                    'users.id',
                    '=',
                    'm.user_id',
                )
                ->where(
                    'm.conversation_id',
                    $row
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
                );

        if (
            ! empty(
                $data[
                    'before'
                ]
            )
        ) {
            $query->where(
                'm.id',
                '<',
                $data[
                    'before'
                ],
            );
        }

        $messages =
            $query
                ->orderByDesc(
                    'm.id',
                )
                ->limit(
                    50,
                )
                ->get([
                    'm.*',
                    'users.name',
                ])
                ->reverse()
                ->values();

        $messageIds =
            $messages
                ->pluck(
                    'id',
                )
                ->map(
                    fn (
                        mixed $id,
                    ): int => (int) $id,
                )
                ->all();

        $attachments =
            empty(
                $messageIds
            )
                ? collect()
                : DB::table(
                    'workspace_message_attachments',
                )
                    ->whereIn(
                        'message_id',
                        $messageIds,
                    )
                    ->orderBy(
                        'id',
                    )
                    ->get()
                    ->groupBy(
                        'message_id',
                    );

        $reactions =
            empty(
                $messageIds
            )
                ? collect()
                : DB::table(
                    'workspace_message_reactions as r',
                )
                    ->join(
                        'users as u',
                        'u.id',
                        '=',
                        'r.user_id',
                    )
                    ->whereIn(
                        'r.message_id',
                        $messageIds,
                    )
                    ->orderBy(
                        'r.id',
                    )
                    ->get([
                        'r.message_id',
                        'r.user_id',
                        'r.reaction',
                        'u.name',
                    ])
                    ->groupBy(
                        'message_id',
                    );

        $replyParentIds = $messages->pluck('reply_to_id')->filter()->unique()->values()->all();

        $replyParents = $replyParentIds === []
            ? collect()
            : DB::table('workspace_messages as parent')
                ->join('users as parent_user', 'parent_user.id', '=', 'parent.user_id')
                ->whereIn('parent.id', $replyParentIds)
                ->get(['parent.id', 'parent.body', 'parent.deleted_at', 'parent_user.name'])
                ->keyBy('id');

        $readers = DB::table('workspace_conversation_members as cm')->join('users as u', 'u.id', '=', 'cm.user_id')
            ->where('cm.conversation_id', $row->id)->where('cm.read_receipts', true)->get(['cm.user_id', 'cm.receipt_read_id', 'u.name']);

        $serialized =
            $messages
                ->map(
                    function (
                        object $message,
                    ) use (
                        $attachments,
                        $reactions,
                        $readers,
                        $replyParents,
                        $row,
                        $userId,
                    ): array {
                        $deleted =
                            $message
                                ->deleted_at !==
                            null;

                        $messageReactions =
                            collect(
                                $reactions->get(
                                    $message
                                        ->id,
                                    collect(),
                                ),
                            );

                        $reactionGroups =
                            $deleted
                                ? []
                                : $messageReactions
                                    ->groupBy(
                                        'reaction',
                                    )
                                    ->map(
                                        function (
                                            $items,
                                            string $reaction,
                                        ) use (
                                            $userId,
                                        ): array {
                                            return [
                                                'reaction' => $reaction,

                                                'count' => $items
                                                    ->count(),

                                                'reacted_by_me' => $items->contains(
                                                    fn (
                                                        object $item,
                                                    ): bool => (int) $item
                                                        ->user_id ===
                                                        $userId,
                                                ),

                                                'users' => $items->map(fn (object $item): array => ['id' => (int) $item->user_id, 'name' => $item->name])->values()->all(),
                                                'people' => $items
                                                    ->pluck(
                                                        'name',
                                                    )
                                                    ->values()
                                                    ->all(),
                                            ];
                                        },
                                    )
                                    ->values()
                                    ->all();

                        return [
                            'id' => (int) $message
                                ->id,

                            'conversation_id' => (int) $message
                                ->conversation_id,

                            'user_id' => (int) $message
                                ->user_id,

                            'request_id' => $message
                                ->request_id,

                            'body' => $deleted
                                    ? ''
                                    : $message
                                        ->body,

                            'name' => $message
                                ->name,

                            'created_at' => $message
                                ->created_at,

                            'updated_at' => $message
                                ->updated_at,

                            'deleted_at' => $message
                                ->deleted_at,

                            'reactions' => $reactionGroups,
                            'pinned_at' => $message->pinned_at,
                            'reply_to' => app(ConversationDirectory::class)->replyPreview($replyParents->get($message->reply_to_id)),
                            'read_by' => $readers->filter(fn (object $reader): bool => (int) $reader->user_id !== (int) $message->user_id && (int) $reader->receipt_read_id >= (int) $message->id)->pluck('name')->values()->all(),

                            'attachments' => $deleted
                                    ? []
                                    : collect(
                                        $attachments->get(
                                            $message
                                                ->id,
                                            collect(),
                                        ),
                                    )
                                        ->map(
                                            fn (
                                                object $attachment,
                                            ): array => [
                                                'id' => (int) $attachment
                                                    ->id,

                                                'name' => $attachment
                                                    ->original_name,

                                                'mime' => $attachment
                                                    ->mime_type,

                                                'size' => (int) $attachment
                                                    ->size,

                                                'kind' => $attachment
                                                    ->kind,

                                                'url' => '/api/team-space/'
                                                    .$row
                                                        ->id
                                                    .'/messages?attachment='
                                                    .$attachment
                                                        ->id,
                                            ],
                                        )
                                        ->values()
                                        ->all(),
                        ];
                    },
                );

        if (empty($data['before']) && ($data['mark_read'] ?? true)) {
            $latestMessageId =
                (int) (
                    DB::table(
                        'workspace_messages',
                    )
                        ->where(
                            'conversation_id',
                            $row
                                ->id,
                        )
                        ->max(
                            'id',
                        )
                    ?? 0
                );

            DB::table(
                'workspace_conversation_members',
            )
                ->where(
                    'conversation_id',
                    $row
                        ->id,
                )
                ->where(
                    'user_id',
                    $userId,
                )
                ->update([
                    'last_read_id' => $latestMessageId,
                ]);
            DB::table('workspace_conversation_members')->where('conversation_id', $row->id)->where('user_id', $userId)
                ->where('read_receipts', true)->update(['receipt_read_id' => $latestMessageId]);
            DB::table('workspace_notifications')->where('organization_id', $row->organization_id)->where('user_id', $userId)
                ->where('event_key', 'like', 'message:'.$row->id.':%')->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        }

        $participant =
            app(ConversationSetup::class)->directParticipant(
                $row,
                $userId,
            );

        return response()->json([
            'conversation' => [
                'id' => (int) $row
                    ->id,

                'organization_id' => (int) $row
                    ->organization_id,

                'created_by' => (int) $row
                    ->created_by,
                'avatar_url' => $row->avatar_path ? route('team-space.avatar', ['conversation' => $row->id, 'version' => strtotime($row->updated_at)]) : null,

                'kind' => $row
                    ->kind,

                'name' => $row
                    ->name,

                'display_name' => $participant
                    ?->name
                    ?? $row
                        ->name,

                'description' => $row
                    ->description,

                'is_private' => true,

                'created_at' => $row
                    ->created_at,

                'updated_at' => $row
                    ->updated_at,

                'archived_at' => $row
                    ->member_archived_at
                    ?? null,

                'is_archived' => (
                    $row
                        ->member_archived_at
                    ?? null
                ) !== null,

                'unread_count' => 0,

                'latest_message_id' => null,

                'latest_preview' => null,

                'latest_sender_name' => null,

                'latest_at' => null,

                'latest_has_attachments' => false,

                'participant_user_id' => $participant
                    ?->id,

                'is_online' => $participant
                        ? app(ConversationDirectory::class)->isUserOnline(
                            app(ConversationSetup::class)->organizationId(),
                            (int) $participant
                                ->id,
                        )
                        : false,
            ],

            'messages' => $serialized,
            'restriction' => app(MessageRestrictions::class)->forSender($row, $userId),

            'members' => app(ConversationDirectory::class)->serializeMembers(
                (int) $row
                    ->id,
            ),

            'can_manage' => $row
                ->kind ===
                'group'
                && app(ConversationAdmins::class)->contains($row, (int) $request->user()->id),
        ]);
    }
}
