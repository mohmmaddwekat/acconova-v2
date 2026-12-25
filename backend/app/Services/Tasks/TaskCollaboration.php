<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Services\Collaboration\MentionNotifier;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Task comments, checklist subtasks and private file attachments.
 */
class TaskCollaboration
{
    public function __construct(private readonly TaskActivityLog $activity, private readonly MentionNotifier $mentions) {}

    public function comment(Request $request, Task $task, string $body): JsonResponse
    {
        $organization = app(TenantContext::class)->id();

        $id = DB::table('task_comments')->insertGetId([
            'organization_id' => $organization,
            'task_id' => $task->id,
            'user_id' => $request->user()->id,
            'body' => $body,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->activity->log($task, $request, 'commented');
        $this->mentions->notify($organization, $request->user(), $body, 'task-comment:'.$task->id.':'.$id, '/app/task-management/'.$task->id);

        return response()->json(['id' => $id], 201);
    }

    public function addSubtask(Request $request, Task $task, string $title): JsonResponse
    {
        $position = (int) DB::table('task_subtasks')->where('task_id', $task->id)->max('position') + 1;

        $id = DB::table('task_subtasks')->insertGetId([
            'organization_id' => app(TenantContext::class)->id(),
            'task_id' => $task->id,
            'title' => $title,
            'is_completed' => false,
            'position' => $position,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->activity->log($task, $request, 'subtask.created');

        return response()->json(['id' => $id], 201);
    }

    public function toggleSubtask(Request $request, Task $task, string $subtask): JsonResponse
    {
        $row = DB::table('task_subtasks')->where('task_id', $task->id)->where('id', $subtask)->first();
        abort_unless($row, 404);

        DB::table('task_subtasks')->where('id', $row->id)->update([
            'is_completed' => ! (bool) $row->is_completed,
            'updated_at' => now(),
        ]);

        $this->activity->log($task, $request, 'subtask.updated');

        return response()->json(['saved' => true]);
    }

    public function attach(Request $request, Task $task, UploadedFile $file): JsonResponse
    {
        $organization = app(TenantContext::class)->id();
        $path = $file->store('task-attachments/'.$organization.'/'.$task->id, 'local');

        $id = DB::table('task_attachments')->insertGetId([
            'organization_id' => $organization,
            'task_id' => $task->id,
            'uploaded_by' => $request->user()->id,
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->activity->log($task, $request, 'attachment.uploaded');

        return response()->json(['id' => $id], 201);
    }

    public function download(Task $task, string $attachment): StreamedResponse
    {
        $file = DB::table('task_attachments')->where('task_id', $task->id)->where('id', $attachment)->first();
        abort_unless($file, 404);
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->original_name);
    }
}
