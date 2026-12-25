<?php

namespace App\Http\Controllers\Collaboration;

use App\Actions\Collaboration\AddRecordComment;
use App\Actions\Collaboration\AddRecordTag;
use App\Actions\Collaboration\RemoveRecordTag;
use App\Http\Controllers\Controller;
use App\Http\Requests\Collaboration\AddRecordCommentRequest;
use App\Http\Requests\Collaboration\AddRecordTagRequest;
use App\Http\Requests\Collaboration\ManageRecordCollaborationRequest;
use App\Http\Requests\Collaboration\RecordCollaborationRequest;
use App\Http\Resources\RecordCollaborationResource;
use App\Queries\Collaboration\RecordCollaborationQuery;
use App\Services\Collaboration\CollaborationRecordResolver;
use Illuminate\Http\JsonResponse;

/**
 * The collaboration summary, tags and comments of any record. Each request
 * class resolves and authorizes the target record first.
 */
class RecordCollaborationController extends Controller
{
    public function index(
        RecordCollaborationRequest $request,
        RecordCollaborationQuery $query,
        CollaborationRecordResolver $records,
    ): RecordCollaborationResource {
        $type = $request->recordType();
        $id = (int) $request->record()->getKey();

        return new RecordCollaborationResource([
            'tags' => $query->tags($type, $id),
            'comments' => $query->comments($type, $id),
            'attachments' => $query->attachments($type, $id),
            'reminders' => $query->reminders($type, $id, $request->user()->id),
            'mentionables' => $query->mentionables(),
            'relationships' => $type === 'party' ? $records->partyRelationships($id) : [],
        ], $type, $id);
    }

    public function addTag(AddRecordTagRequest $request, AddRecordTag $action): JsonResponse
    {
        $action->execute($request->recordType(), $request->record(), $request->validated('name'), $request->validated('color'));

        return response()->json(['ok' => true], 201);
    }

    public function removeTag(ManageRecordCollaborationRequest $request, RemoveRecordTag $action): JsonResponse
    {
        $action->execute($request->recordType(), $request->record(), (int) $request->route('tag'));

        return response()->json(['ok' => true]);
    }

    public function comment(AddRecordCommentRequest $request, AddRecordComment $action): JsonResponse
    {
        $id = $action->execute($request->user(), $request->recordType(), $request->record(), $request->validated('body'));

        return response()->json(['id' => $id], 201);
    }
}
