<?php

namespace App\Http\Controllers\Collaboration;

use App\Actions\Collaboration\CompleteRecordReminder;
use App\Actions\Collaboration\CreateRecordReminder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Collaboration\CreateRecordReminderRequest;
use App\Http\Requests\Collaboration\RecordCollaborationRequest;
use Illuminate\Http\JsonResponse;

/**
 * A user's own reminders on a record.
 */
class RecordReminderController extends Controller
{
    public function store(CreateRecordReminderRequest $request, CreateRecordReminder $action): JsonResponse
    {
        $id = $action->execute(
            $request->user(),
            $request->recordType(),
            $request->record(),
            $request->validated('due_at'),
            $request->validated('note'),
        );

        return response()->json(['id' => $id], 201);
    }

    public function complete(RecordCollaborationRequest $request, CompleteRecordReminder $action): JsonResponse
    {
        $action->execute($request->user(), $request->recordType(), $request->record(), (int) $request->route('reminder'));

        return response()->json(['ok' => true]);
    }
}
