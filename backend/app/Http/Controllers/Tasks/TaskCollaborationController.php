<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\EditTaskRequest;
use App\Http\Requests\Tasks\StoreTaskAttachmentRequest;
use App\Http\Requests\Tasks\StoreTaskCommentRequest;
use App\Http\Requests\Tasks\StoreTaskSubtaskRequest;
use App\Http\Requests\Tasks\ViewTaskRequest;
use App\Services\Tasks\TaskCollaboration;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Task comments, checklist subtasks and file attachments.
 */
class TaskCollaborationController extends Controller
{
    public function __construct(private readonly TaskCollaboration $collaboration) {}

    public function comment(StoreTaskCommentRequest $request, string $task): JsonResponse
    {
        return $this->collaboration->comment($request, $request->task(), $request->validated('body'));
    }

    public function subtask(StoreTaskSubtaskRequest $request, string $task): JsonResponse
    {
        return $this->collaboration->addSubtask($request, $request->task(), $request->validated('title'));
    }

    public function toggleSubtask(EditTaskRequest $request, string $task, string $subtask): JsonResponse
    {
        return $this->collaboration->toggleSubtask($request, $request->task(), $subtask);
    }

    public function attachment(StoreTaskAttachmentRequest $request, string $task): JsonResponse
    {
        return $this->collaboration->attach($request, $request->task(), $request->file('file'));
    }

    public function downloadAttachment(ViewTaskRequest $request, string $task, string $attachment): StreamedResponse
    {
        return $this->collaboration->download($request->task(), $attachment);
    }
}
