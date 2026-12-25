<?php

namespace App\Http\Requests\Tasks;

use App\Models\Task;
use App\Support\TaskAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request about one task (route `task`): the task must be found (visible to the user unless
 * `$mustBeVisible` is off) and, for writes, editable by them. Finding it comes before validation.
 */
class TaskItemRequest extends FormRequest
{
    protected bool $mustBeVisible = true;

    protected bool $mustBeEditable = false;

    private ?Task $task = null;

    public function authorize(): bool
    {
        $query = $this->mustBeVisible ? TaskAccess::applyVisible(Task::query(), $this->user()) : Task::query();
        $this->task = $query->findOrFail($this->route('task'));

        abort_unless(! $this->mustBeEditable || TaskAccess::canUpdate($this->task, $this->user()), 403);

        return true;
    }

    public function task(): Task
    {
        return $this->task;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
