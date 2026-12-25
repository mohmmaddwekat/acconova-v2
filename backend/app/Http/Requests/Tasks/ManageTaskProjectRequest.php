<?php

namespace App\Http\Requests\Tasks;

use App\Models\TaskProject;
use App\Support\TaskAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Managing task projects: needs the projects permission, and for an existing project (route `project`) the project
 * must exist before the input is validated.
 */
class ManageTaskProjectRequest extends FormRequest
{
    private ?TaskProject $project = null;

    public function authorize(): bool
    {
        abort_unless(TaskAccess::allowed('tasks.projects_manage') || TaskAccess::allowed('tasks.projects.manage'), 403);

        if ($this->route('project') !== null) {
            $this->project = TaskProject::findOrFail($this->route('project'));
        }

        return true;
    }

    public function project(): TaskProject
    {
        return $this->project;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
