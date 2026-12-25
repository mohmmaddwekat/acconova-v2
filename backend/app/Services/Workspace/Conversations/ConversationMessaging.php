<?php

namespace App\Services\Workspace\Conversations;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reading, sending and editing messages, attachments and conversation actions.
 */
class ConversationMessaging
{
    /**
     * Archive or restore only the authenticated member's conversation row.
     */
    public function handleConversationAction(
        Request $request,
    ): JsonResponse {
        $data =
            $request->validate([
                'action' => [
                    'required',

                    Rule::in([
                        'archive',
                        'restore',
                    ]),
                ],

                'conversation_id' => [
                    'required',
                    'integer',
                    'min:1',
                ],
            ]);

        $row =
            app(ConversationSetup::class)->conversation(
                $request,
                (string) $data[
                    'conversation_id'
                ],
                true,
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
                $request
                    ->user()
                    ->id,
            )
            ->update([
                'archived_at' => $data[
                        'action'
                    ] ===
                    'archive'
                        ? now()
                        : null,
            ]);

        return response()->json([
            'saved' => true,

            'archived' => $data[
                    'action'
                ] ===
                'archive',
        ]);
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
        return app(ConversationMessageReader::class)->messages($request, $conversation);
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
        return app(ConversationMessageSender::class)->send($request, $conversation);
    }

    /**
     * Edit, react to, hide-for-me, or unsend a message using the existing
     * message route.
     */
    public function updateMessage(
        Request $request,
        string $conversation,
        string $message,
    ): JsonResponse {
        return app(ConversationMessageEditor::class)->updateMessage($request, $conversation, $message);
    }
}
