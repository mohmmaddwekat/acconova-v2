<?php

namespace App\Http\Controllers\Workspace;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Models\BackupJob;
use App\Models\BackupRun;
use App\Services\Backup\WorkspaceBackupService;
use App\Services\Backup\WorkspaceRestoreService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WorkspaceBackupController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly WorkspaceBackupService $backups,
        private readonly WorkspaceRestoreService $restores,
    ) {}

    public function overview(): JsonResponse
    {
        $this->authorizeManager();

        return response()->json([
            'groups' => collect($this->backups->groups())->map(fn (array $group, string $key): array => ['key' => $key, 'ar' => $group['ar'], 'en' => $group['en']])->values()->all(),
            'jobs' => BackupJob::query()->where('organization_id', $this->context->id())->orderBy('id')->get()->map(fn (BackupJob $job): array => $this->presentJob($job))->all(),
            'runs' => BackupRun::query()->where('organization_id', $this->context->id())->latest('id')->limit(100)->get()->map(fn (BackupRun $run): array => $this->presentRun($run))->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeManager();

        $job = new BackupJob(['organization_id' => $this->context->id(), 'created_by' => $request->user()->id]);

        return $this->save($job, $request);
    }

    public function update(Request $request, int $job): JsonResponse
    {
        $this->authorizeManager();

        return $this->save($this->findJob($job), $request);
    }

    public function destroy(int $job): JsonResponse
    {
        $this->authorizeManager();
        $this->findJob($job)->delete();

        return response()->json(['ok' => true]);
    }

    public function run(Request $request, int $job): JsonResponse
    {
        $this->authorizeManager();

        $found = $this->findJob($job);
        $run = $this->backups->start($found, $request->user()->id, 'manual');

        Bus::dispatchAfterResponse(fn () => $this->backups->execute($run));

        return response()->json($this->presentRun($run), 202);
    }

    public function download(int $run): StreamedResponse
    {
        $this->authorizeManager();

        $found = $this->findRun($run);
        abort_unless($found->status === 'completed' && $found->file_name && Storage::disk('local')->exists($found->relativePath()), 404);

        return Storage::disk('local')->download($found->relativePath(), $found->file_name);
    }

    public function destroyRun(int $run): JsonResponse
    {
        $this->authorizeManager();

        $found = $this->findRun($run);
        $this->backups->deleteFile($found);
        $found->delete();

        return response()->json(['ok' => true]);
    }

    /** Reads an uploaded ZIP or a saved backup and tells the owner what it holds, before anything changes. */
    public function inspectRestore(Request $request): JsonResponse
    {
        $this->authorizeOwner();

        $request->validate(['file' => ['nullable', 'file', 'max:'.config('backup.max_restore_upload_kb')], 'run_id' => ['nullable', 'integer']]);
        $token = null;

        if ($request->hasFile('file')) {
            $token = Str::random(40);
            $request->file('file')->storeAs($this->uploads(), $token.'.zip', 'local');
            $path = Storage::disk('local')->path($this->uploads().'/'.$token.'.zip');
        } else {
            $path = $this->savedPath($this->findRun((int) $request->input('run_id')));
        }

        try {
            $summary = $this->restores->inspect($path, $this->context->organization());
        } catch (RuntimeException $exception) {
            if ($token) {
                Storage::disk('local')->delete($this->uploads().'/'.$token.'.zip');
            }

            return response()->json(['message' => $exception->getMessage(), 'code' => $exception->getMessage()], 422);
        }

        return response()->json($summary + ['token' => $token, 'workspace' => $this->context->organization()->name]);
    }

    public function restore(Request $request): JsonResponse
    {
        $this->authorizeOwner();

        $data = $request->validate(['token' => ['nullable', 'string', 'size:40', 'regex:/^[A-Za-z0-9]+$/'], 'run_id' => ['nullable', 'integer'], 'groups' => ['required', 'array', 'min:1'], 'groups.*' => ['string'], 'confirm' => ['required', 'string']]);
        $organization = $this->context->organization();

        if (trim($data['confirm']) !== $organization->name) {
            return response()->json(['message' => 'confirm', 'code' => 'confirm'], 422);
        }

        $upload = ! empty($data['token']);
        $path = $upload ? Storage::disk('local')->path($this->uploads().'/'.$data['token'].'.zip') : $this->savedPath($this->findRun((int) ($data['run_id'] ?? 0)));
        abort_unless(is_file($path), 404);

        $groups = $this->backups->validGroups($data['groups']);
        $run = $this->backups->startAdhoc($organization->id, $groups, $request->user()->id, 'restore', 'Restore');

        Bus::dispatchAfterResponse(function () use ($run, $path, $groups, $upload, $request): void {
            $this->restores->restore($run, $path, $groups, $request->user()->id);

            if ($upload) {
                @unlink($path);
            }
        });

        return response()->json($this->presentRun($run), 202);
    }

    private function save(BackupJob $job, Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'run_type' => ['required', Rule::in(['manual', 'scheduler'])],
            'schedule_type' => ['required_if:run_type,scheduler', 'nullable', Rule::in(['daily', 'weekly', 'monthly'])],
            'day_of_week' => ['nullable', 'integer', 'between:0,6'],
            'day_of_month' => ['nullable', 'integer', 'between:1,31'],
            'hour' => ['nullable', 'integer', 'between:0,23'],
            'minute' => ['nullable', 'integer', 'between:0,59'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['string'],
            'keep_last' => ['nullable', 'integer', 'between:1,60'],
            'email_to' => ['nullable', 'email', 'max:190'],
            'email_only_errors' => ['sometimes', 'boolean'],
        ]);

        $groups = $this->backups->validGroups($data['groups']);

        if ($groups === []) {
            return response()->json(['message' => 'Choose at least one group.', 'errors' => ['groups' => ['Choose at least one group.']]], 422);
        }

        $job->fill([
            'name' => trim($data['name']),
            'run_type' => $data['run_type'],
            'schedule_type' => $data['run_type'] === 'scheduler' ? $data['schedule_type'] : null,
            'day_of_week' => $data['day_of_week'] ?? null,
            'day_of_month' => $data['day_of_month'] ?? null,
            'hour' => $data['hour'] ?? 2,
            'minute' => $data['minute'] ?? 0,
            'groups' => $groups,
            'keep_last' => $data['keep_last'] ?? 10,
            'email_to' => $data['email_to'] ?? null,
            'email_only_errors' => (bool) ($data['email_only_errors'] ?? false),
        ]);
        $job->next_run_at = $this->backups->nextRun($job);
        $job->save();

        return response()->json($this->presentJob($job), $job->wasRecentlyCreated ? 201 : 200);
    }

    private function authorizeOwner(): void
    {
        abort_unless($this->context->role() === OrganizationRole::Owner, 403);
    }

    private function uploads(): string
    {
        return config('backup.disk_path').'/'.$this->context->id().'/uploads';
    }

    private function savedPath(BackupRun $run): string
    {
        abort_unless($run->status === 'completed' && $run->file_name && Storage::disk('local')->exists($run->relativePath()), 404);

        return Storage::disk('local')->path($run->relativePath());
    }

    private function authorizeManager(): void
    {
        abort_unless(in_array($this->context->role(), [OrganizationRole::Owner, OrganizationRole::Admin], true), 403);
    }

    private function findJob(int $id): BackupJob
    {
        return BackupJob::query()->where('organization_id', $this->context->id())->findOrFail($id);
    }

    private function findRun(int $id): BackupRun
    {
        return BackupRun::query()->where('organization_id', $this->context->id())->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function presentJob(BackupJob $job): array
    {
        return $job->only(['id', 'name', 'run_type', 'schedule_type', 'day_of_week', 'day_of_month', 'hour', 'minute', 'groups', 'keep_last', 'email_to', 'email_only_errors']) + [
            'next_run_at' => $job->next_run_at?->toIso8601String(),
            'last_run_at' => $job->last_run_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentRun(BackupRun $run): array
    {
        return $run->only(['id', 'backup_job_id', 'job_name', 'run_type', 'status', 'file_name', 'size_bytes', 'tables_count', 'rows_count', 'groups', 'error']) + [
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ];
    }
}
