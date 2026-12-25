<?php

namespace App\Actions\Tasks;

use App\Models\TaskProject;

class SaveTaskProject
{
    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function create(array $data, int $userId): TaskProject
    {
        return TaskProject::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'accent' => $data['color'] ?? null,
            'starts_on' => $data['starts_on'] ?? null,
            'due_on' => $data['due_on'] ?? null,
            'created_by' => $userId,
            'status' => 'active',
        ]);
    }

    /**
     * Apply only the fields that were sent.
     *
     * @param  array<string, mixed>  $data  validated input
     * @return array<string, mixed> the project as the screen shows it
     */
    public function update(TaskProject $project, array $data): array
    {
        $payload = [];

        if (array_key_exists('name', $data)) {
            $payload['name'] = trim($data['name']);
        }
        if (array_key_exists('description', $data)) {
            $payload['description'] = $data['description'];
        }
        if (array_key_exists('color', $data)) {
            $payload['accent'] = $data['color'];
        }
        if (array_key_exists('starts_on', $data)) {
            $payload['starts_on'] = $data['starts_on'];
        }
        if (array_key_exists('due_on', $data)) {
            $payload['due_on'] = $data['due_on'];
        }

        $project->update($payload);

        return [
            'id' => $project->id,
            'name' => $project->name,
            'description' => $project->description,
            'color' => $project->accent ?: 'blue',
            'starts_on' => $project->starts_on?->toDateString(),
            'due_on' => $project->due_on?->toDateString(),
        ];
    }

    public function delete(TaskProject $project): void
    {
        abort_if($project->tasks()->operational()->count() > 0, 422, 'Move or archive the project tasks before deleting this project.');

        $project->delete();
    }
}
