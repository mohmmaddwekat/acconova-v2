<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\ConversationMemberRequest;
use App\Http\Requests\Workspace\RestrictConversationMemberRequest;
use App\Http\Requests\Workspace\SetConversationAdminRequest;
use App\Services\Workspace\Conversations\ConversationMembers;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceMessageMemberController extends Controller
{
    public function __construct(private readonly ConversationMembers $members) {}

    public function show(ConversationMemberRequest $request, string $conversation, string $member): JsonResponse
    {
        return response()->json($this->members->profile($request->conversation(), (int) $request->user()->id, $member));
    }

    public function avatar(ConversationMemberRequest $request, string $conversation, string $member): StreamedResponse
    {
        return $this->members->avatar($member);
    }

    public function update(RestrictConversationMemberRequest $request, string $conversation, string $member): JsonResponse
    {
        $this->members->restrict($request->conversation(), (int) $request->user()->id, $member, $request->validated());

        return response()->json(['saved' => true]);
    }

    public function admin(SetConversationAdminRequest $request, string $conversation, string $member): JsonResponse
    {
        $this->members->setAdmin((int) $request->user()->id, $conversation, $member, (bool) $request->validated('is_admin'));

        return response()->json(['saved' => true]);
    }
}
