<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Http\Resources\SmartImportDraftResource;
use App\Queries\AI\SmartImportDraftQuery;
use App\Services\AI\Tools\SmartImportRollbackTool;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use RuntimeException;

class SmartImportDraftController extends Controller
{
    /**
     * List a conversation's import drafts with their live commit progress.
     */
    public function index(Request $request, int $conversation, SmartImportDraftQuery $query): AnonymousResourceCollection
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'ai.assistant.use');

        return SmartImportDraftResource::collection($query->forConversation($request->user(), $conversation));
    }

    /**
     * Undo a committed draft through the same guarded tool the assistant uses.
     */
    public function rollback(Request $request, int $draft, SmartImportDraftQuery $query, SmartImportRollbackTool $tool): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'ai.business_data.write');

        $record = $query->ownedBy($request->user(), $draft)->load('conversation');

        try {
            $result = $tool->rollbackApproved($request->user(), $record->id, $record->conversation);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        unset($result['audit']);

        return response()->json(['data' => $result]);
    }
}
