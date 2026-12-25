<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Workspace\Conversations\ConversationDirectory;
use App\Services\Workspace\Conversations\ConversationMessaging;
use App\Services\Workspace\Conversations\ConversationSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceConversationController extends Controller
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
        return app(ConversationDirectory::class)->index($request);
    }

    /**
     * Return Organization members available for direct messages or groups,
     * enriched with recent online-presence information.
     */
    public function people(
        Request $request,
    ): JsonResponse {
        return app(ConversationDirectory::class)->people($request);
    }

    /**
     * Create/reuse a conversation or apply a per-user archive/restore action.
     */
    public function store(
        Request $request,
    ): JsonResponse {
        return app(ConversationSetup::class)->store($request);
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
        return app(ConversationMessaging::class)->messages($request, $conversation);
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
        return app(ConversationMessaging::class)->send($request, $conversation);
    }

    /**
     * Replace the member list for a managed group.
     */
    public function members(
        Request $request,
        string $conversation,
    ): JsonResponse {
        return app(ConversationDirectory::class)->members($request, $conversation);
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
        return app(ConversationMessaging::class)->updateMessage($request, $conversation, $message);
    }
}
