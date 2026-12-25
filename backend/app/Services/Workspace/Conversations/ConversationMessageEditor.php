<?php

namespace App\Services\Workspace\Conversations;

use App\Services\Collaboration\MessageRestrictions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Edits, deletes and reacts to existing messages.
 */
class ConversationMessageEditor
{
    /**
     * Edit, react to, hide-for-me, or unsend a message using the existing
     * message route.
     */
    public function updateMessage(
        Request $request,
        string $conversation,
        string $message,
    ): JsonResponse {
        app(ConversationMessageSender::class)->touchPresence(
            $request,
        );

        $row =
            app(ConversationSetup::class)->conversation(
                $request,
                $conversation,
                true,
            );

        $entry =
            DB::table(
                'workspace_messages',
            )
                ->where(
                    'conversation_id',
                    $row
                        ->id,
                )
                ->where(
                    'id',
                    $message,
                )
                ->first();

        abort_unless(
            $entry,
            404,
        );

        /*
         * DELETE supports:
         * - for_me: any visible message disappears only for this user.
         * - everyone: only the original sender may unsend globally.
         */
        if (
            $request->isMethod(
                'DELETE',
            )
        ) {
            $data =
                $request->validate([
                    'mode' => [
                        'nullable',

                        Rule::in([
                            'for_me',
                            'everyone',
                        ]),
                    ],
                ]);

            $mode =
                $data[
                    'mode'
                ]
                ?? 'for_me';

            if (
                $mode ===
                'everyone'
            ) {
                abort_unless(
                    (int) $entry
                        ->user_id ===
                    (int) $request
                        ->user()
                        ->id,
                    403,
                );

                DB::table(
                    'workspace_messages',
                )
                    ->where(
                        'id',
                        $entry
                            ->id,
                    )
                    ->whereNull(
                        'deleted_at',
                    )
                    ->update([
                        'deleted_at' => now(),

                        'updated_at' => now(),
                    ]);

                DB::table(
                    'workspace_message_reactions',
                )
                    ->where(
                        'message_id',
                        $entry
                            ->id,
                    )
                    ->delete();
            } else {
                DB::table(
                    'workspace_message_user_hides',
                )
                    ->updateOrInsert(
                        [
                            'message_id' => $entry
                                ->id,

                            'user_id' => $request
                                ->user()
                                ->id,
                        ],
                        [
                            'organization_id' => app(ConversationSetup::class)->organizationId(),

                            'conversation_id' => $row
                                ->id,

                            'hidden_at' => now(),

                            'updated_at' => now(),

                            'created_at' => now(),
                        ],
                    );
            }

            return response()->json([
                'saved' => true,
            ]);
        }

        /*
         * PATCH with reaction toggles/replaces this user's reaction.
         */
        if (
            $request->has(
                'reaction',
            )
        ) {
            $data =
                $request->validate([
                    'reaction' => [
                        'required',
                        'string',
                        'max:16',

                        Rule::in([
                            '👍',
                            '❤️',
                            '😂',
                            '🎉',
                            '😮',
                            '😢',
                        ]),
                    ],
                ]);

            abort_if(
                $entry
                    ->deleted_at !==
                null,
                422,
            );

            $existingReaction =
                DB::table(
                    'workspace_message_reactions',
                )
                    ->where(
                        'message_id',
                        $entry
                            ->id,
                    )
                    ->where(
                        'user_id',
                        $request
                            ->user()
                            ->id,
                    )
                    ->first();

            if (
                $existingReaction
                && $existingReaction
                    ->reaction ===
                    $data[
                        'reaction'
                    ]
            ) {
                DB::table(
                    'workspace_message_reactions',
                )
                    ->where(
                        'id',
                        $existingReaction
                            ->id,
                    )
                    ->delete();
            } else {
                DB::table(
                    'workspace_message_reactions',
                )
                    ->updateOrInsert(
                        [
                            'message_id' => $entry
                                ->id,

                            'user_id' => $request
                                ->user()
                                ->id,
                        ],
                        [
                            'organization_id' => app(ConversationSetup::class)->organizationId(),

                            'conversation_id' => $row
                                ->id,

                            'reaction' => $data[
                                    'reaction'
                                ],

                            'updated_at' => now(),

                            'created_at' => now(),
                        ],
                    );
            }

            return response()->json([
                'saved' => true,
            ]);
        }

        /*
         * Normal PATCH edits only a message owned by the current user.
         */
        abort_if(app(MessageRestrictions::class)->forSender($row, (int) $request->user()->id) !== null, 403, 'Messaging is restricted for this conversation.');

        $data =
            $request->validate([
                'body' => [
                    'required',
                    'string',
                    'max:10000',
                ],
            ]);

        abort_unless(
            (int) $entry
                ->user_id ===
            (int) $request
                ->user()
                ->id,
            403,
        );

        abort_if(
            $entry
                ->deleted_at !==
            null,
            422,
        );

        DB::table(
            'workspace_messages',
        )
            ->where(
                'id',
                $entry
                    ->id,
            )
            ->update([
                'body' => trim(
                    $data[
                        'body'
                    ],
                ),

                'updated_at' => now(),
            ]);

        return response()->json([
            'saved' => true,
        ]);
    }
}
