<?php

namespace App\Services\Workspace\Conversations;

use App\Services\Collaboration\MessageRestrictions;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends a new message with its attachments.
 */
class ConversationMessageSender
{
    /**
     * Record a lightweight last-seen heartbeat for this Organization.
     */
    public function touchPresence(
        Request $request,
    ): void {
        DB::table(
            'workspace_user_presence',
        )->upsert([
            [
                'organization_id' => app(ConversationSetup::class)->organizationId(),

                'user_id' => (int) $request
                    ->user()
                    ->id,

                'last_seen_at' => now(),

                'created_at' => now(),

                'updated_at' => now(),
            ],
        ], [
            'organization_id',
            'user_id',
        ], [
            'last_seen_at',
            'updated_at',
        ]);
    }

    /**
     * Send one text/media message.
     *
     * New activity restores the conversation for members who had only archived
     * it from their own inbox.
     */
    public function send(
        Request $request,
        string $conversation,
    ): JsonResponse {
        $this->touchPresence(
            $request,
        );

        $maxFiles =
            (int) config(
                'team-space.max_files_per_message',
                5,
            );

        $maxFileKb =
            (int) config(
                'team-space.max_file_kb',
                51200,
            );

        $data =
            $request->validate([
                'body' => [
                    'nullable',
                    'string',
                    'max:10000',
                    'required_without:attachments',
                ],

                'request_id' => [
                    'required',
                    'uuid',
                ],

                'reply_to_id' => [
                    'nullable',
                    'integer',
                ],

                'attachments' => [
                    'sometimes',
                    'array',
                    'max:'
                    .$maxFiles,
                ],

                'attachments.*' => [
                    'file',
                    'max:'
                    .$maxFileKb,

                    'mimetypes:'
                    .'image/jpeg,'
                    .'image/png,'
                    .'image/webp,'
                    .'image/gif,'
                    .'video/mp4,'
                    .'video/webm,'
                    .'video/quicktime,'
                    .'audio/mpeg,'
                    .'audio/mp4,'
                    .'audio/webm,'
                    .'audio/ogg,'
                    .'audio/wav,'
                    .'audio/x-wav',
                ],
            ]);

        $row =
            app(ConversationSetup::class)->conversation(
                $request,
                $conversation,
                true,
            );

        abort_if(app(MessageRestrictions::class)->forSender($row, (int) $request->user()->id) !== null, 403, 'Messaging is restricted for this conversation.');

        $replyToId = null;

        if (! empty($data['reply_to_id'])) {
            $replyToId = DB::table('workspace_messages')
                ->where('id', $data['reply_to_id'])
                ->where('conversation_id', $row->id)
                ->whereNull('deleted_at')
                ->value('id');

            abort_if($replyToId === null, 422, 'The message you are replying to is not available.');
        }

        $existing =
            DB::table(
                'workspace_messages',
            )
                ->where(
                    'conversation_id',
                    $row
                        ->id,
                )
                ->where(
                    'user_id',
                    $request
                        ->user()
                        ->id,
                )
                ->where(
                    'request_id',
                    $data[
                        'request_id'
                    ],
                )
                ->first();

        if ($existing) {
            return response()->json([
                'id' => (int) $existing
                    ->id,
            ]);
        }

        $disk =
            (string) config(
                'team-space.disk',
                'local',
            );

        $storedFiles = [];

        try {
            foreach (
                $request->file(
                    'attachments',
                    [],
                ) as $file
            ) {
                $path =
                    $file->store(
                        'team-space/'
                        .app(ConversationSetup::class)->organizationId()
                        .'/'
                        .$row
                            ->id,
                        $disk,
                    );

                if (! $path) {
                    throw new \RuntimeException(
                        'Could not store Team Space attachment.',
                    );
                }

                $mime =
                    (string) (
                        $file->getMimeType()
                        ?: 'application/octet-stream'
                    );

                $kind =
                    str_starts_with(
                        $mime,
                        'image/',
                    )
                        ? 'image'
                        : (
                            str_starts_with(
                                $mime,
                                'video/',
                            )
                                ? 'video'
                                : 'audio'
                        );

                $storedFiles[] = [
                    'disk' => $disk,

                    'path' => $path,

                    'original_name' => Str::limit(
                        $file
                            ->getClientOriginalName(),
                        255,
                        '',
                    ),

                    'mime_type' => $mime,

                    'size' => (int) $file
                        ->getSize(),

                    'kind' => $kind,
                ];
            }

            $messageId =
                DB::transaction(
                    function () use (
                        $request,
                        $row,
                        $data,
                        $storedFiles,
                        $replyToId,
                    ): int {
                        $messageId =
                            DB::table(
                                'workspace_messages',
                            )
                                ->insertGetId([
                                    'conversation_id' => $row
                                        ->id,

                                    'user_id' => $request
                                        ->user()
                                        ->id,

                                    'reply_to_id' => $replyToId,

                                    'request_id' => $data[
                                            'request_id'
                                        ],

                                    'body' => trim(
                                        (string) (
                                            $data[
                                                'body'
                                            ]
                                            ?? ''
                                        ),
                                    ),

                                    'created_at' => now(),

                                    'updated_at' => now(),
                                ]);

                        foreach (
                            $storedFiles as $file
                        ) {
                            DB::table(
                                'workspace_message_attachments',
                            )->insert([
                                'organization_id' => app(ConversationSetup::class)->organizationId(),

                                'conversation_id' => $row
                                    ->id,

                                'message_id' => $messageId,

                                ...$file,

                                'created_at' => now(),

                                'updated_at' => now(),
                            ]);
                        }

                        DB::table(
                            'workspace_conversations',
                        )
                            ->where(
                                'id',
                                $row
                                    ->id,
                            )
                            ->update([
                                'updated_at' => now(),
                            ]);

                        /*
                         * Messenger-like behavior: if new activity arrives
                         * after a user archived/deleted the thread from their
                         * own list, the active conversation returns.
                         */
                        DB::table(
                            'workspace_conversation_members',
                        )
                            ->where(
                                'conversation_id',
                                $row
                                    ->id,
                            )
                            ->update([
                                'archived_at' => null,
                            ]);

                        app(NotificationCenter::class)->message($row, (int) $messageId, (int) $request->user()->id, $request->user()->name);

                        return (int) $messageId;
                    },
                    3,
                );
        } catch (
            Throwable $exception
        ) {
            foreach (
                $storedFiles as $file
            ) {
                Storage::disk(
                    $file[
                        'disk'
                    ],
                )->delete(
                    $file[
                        'path'
                    ],
                );
            }

            throw $exception;
        }

        return response()->json([
            'id' => $messageId,
        ], 201);
    }
}
