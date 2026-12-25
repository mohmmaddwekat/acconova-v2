<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Writes the activity history entries shown on a task.
 */
class TaskActivityLog
{
    /**
     * Record an immutable task activity event.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        Task $task,
        Request $request,
        string $action,
        array $metadata = [],
    ): void {
        DB::table(
            'task_activity_logs',
        )->insert([
            'organization_id' => app(
                TenantContext::class,
            )->id(),

            'task_id' => $task->id,

            'user_id' => $request
                ->user()
                ->id,

            'action' => $action,

            'metadata' => $metadata === []
                ? null
                : json_encode(
                    $metadata,
                    JSON_UNESCAPED_UNICODE
                        | JSON_UNESCAPED_SLASHES,
                ),

            'created_at' => now(),

            'updated_at' => now(),
        ]);
    }
}
