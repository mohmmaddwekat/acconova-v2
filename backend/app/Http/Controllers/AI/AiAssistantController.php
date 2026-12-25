<?php

namespace App\Http\Controllers\AI;

use App\Actions\AI\CreateAiConversation;
use App\Actions\AI\SendAiMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\AI\ManageAiConversationRequest;
use App\Http\Requests\AI\SendAiMessageRequest;
use App\Http\Requests\AI\StoreAiConversationRequest;
use App\Http\Requests\AI\UseAiAssistantRequest;
use App\Queries\AI\AiConversationQuery;
use App\Services\AI\AiAssistantStatus;
use App\Services\AI\AiWorkRunner;
use Illuminate\Http\JsonResponse;

class AiAssistantController extends Controller
{
    public function status(UseAiAssistantRequest $request, AiAssistantStatus $status): JsonResponse
    {
        return response()->json(['data' => $status->for($request->user())]);
    }

    public function index(UseAiAssistantRequest $request, AiConversationQuery $conversations): JsonResponse
    {
        return response()->json($conversations->paginateFor($request->user()));
    }

    public function store(StoreAiConversationRequest $request, CreateAiConversation $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request->user(), $request->validated())], 201);
    }

    public function show(UseAiAssistantRequest $request, int $conversation, AiConversationQuery $conversations): JsonResponse
    {
        $record = $conversations->ownedBy($request->user(), $conversation);

        return response()->json([
            'data' => [
                'conversation' => $record,
                'messages' => $record->messages()->orderBy('id')->limit(200)->get(),
                'tasks' => $conversations->tasksShownWith($record),
            ],
        ]);
    }

    public function message(SendAiMessageRequest $request, int $conversation, AiConversationQuery $conversations, SendAiMessage $action): JsonResponse
    {
        $record = $conversations->ownedBy($request->user(), $conversation);

        return response()->json(['data' => $action->execute($request->user(), $record, $request->validated())]);
    }

    public function tasks(UseAiAssistantRequest $request, int $conversation, AiConversationQuery $conversations): JsonResponse
    {
        return response()->json(['data' => $conversations->tasks($conversations->ownedBy($request->user(), $conversation))]);
    }

    public function cancelTasks(UseAiAssistantRequest $request, int $conversation, AiConversationQuery $conversations, AiWorkRunner $workRunner): JsonResponse
    {
        $record = $conversations->ownedBy($request->user(), $conversation);

        return response()->json(['data' => ['cancelled' => $workRunner->cancel($record)]]);
    }

    public function destroy(ManageAiConversationRequest $request, int $conversation, AiConversationQuery $conversations): JsonResponse
    {
        $conversations->ownedBy($request->user(), $conversation)->delete();

        return response()->json([], 204);
    }
}
