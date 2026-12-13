<?php

namespace App\Services\Backup;

use App\Models\BackupJob;
use App\Models\BackupRun;
use App\Models\Organization;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Builds a workspace backup: one ZIP holding a manifest plus every selected table as newline-delimited JSON, limited to
 * the workspace's own rows. The ZIP lives on the server's local disk and is read-only evidence: nothing is restored here.
 */
final class WorkspaceBackupService
{
    /** @return array<string, array<string, mixed>> */
    public function groups(): array
    {
        return (array) config('backup.groups');
    }

    /**
     * @param  list<string>  $groups
     * @return list<string>
     */
    public function validGroups(array $groups): array
    {
        return array_values(array_intersect(array_keys($this->groups()), $groups));
    }

    /**
     * @param  list<string>  $groups
     * @return array<string, array{0: string, 1: string}|null> table => parent link for child tables
     */
    public function tablesFor(array $groups): array
    {
        $tables = [];

        foreach ($this->validGroups($groups) as $group) {
            foreach ((array) $this->groups()[$group]['tables'] as $key => $value) {
                $tables[is_array($value) ? $key : $value] = is_array($value) ? $value['via'] : null;
            }
        }

        return $tables;
    }

    public function start(BackupJob $job, ?int $userId, string $runType): BackupRun
    {
        return BackupRun::query()->create([
            'organization_id' => $job->organization_id,
            'backup_job_id' => $job->id,
            'job_name' => $job->name,
            'run_type' => $runType,
            'status' => 'running',
            'groups' => $job->groups,
            'started_at' => now(),
            'created_by' => $userId,
        ]);
    }

    /** @param  list<string>  $groups */
    public function startAdhoc(int $organizationId, array $groups, ?int $userId, string $runType, string $name): BackupRun
    {
        return BackupRun::query()->create([
            'organization_id' => $organizationId,
            'job_name' => $name,
            'run_type' => $runType,
            'status' => 'running',
            'groups' => $this->validGroups($groups),
            'started_at' => now(),
            'created_by' => $userId,
        ]);
    }

    public function execute(BackupRun $run): void
    {
        if ($run->fresh()?->status !== 'running') {
            return;
        }

        @set_time_limit(0);

        $job = $run->backup_job_id ? BackupJob::query()->find($run->backup_job_id) : null;
        $temporary = [];
        $archive = null;

        try {
            $organization = Organization::query()->findOrFail($run->organization_id);
            $name = sprintf('%d-backup-%s-%s-%d.zip', $organization->id, str($run->job_name)->slug()->limit(30, '')->value() ?: 'job', now()->format('Y-m-d-H-i-s'), $run->id);
            Storage::disk('local')->makeDirectory($this->directory($organization->id));
            $path = Storage::disk('local')->path($this->directory($organization->id).'/'.$name);

            $archive = new ZipArchive;

            if ($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the backup file.');
            }

            $tables = [];
            $rows = 0;

            foreach ($this->validGroups((array) $run->groups) as $group) {
                foreach ((array) $this->groups()[$group]['tables'] as $key => $value) {
                    [$table, $via] = is_array($value) ? [$key, $value['via']] : [$value, null];

                    if (! Schema::hasTable($table) || ($via === null && ! Schema::hasColumn($table, 'organization_id'))) {
                        continue;
                    }

                    $file = tempnam(sys_get_temp_dir(), 'bk');
                    $temporary[] = $file;
                    $count = $this->dump($table, $via, $organization->id, $file);
                    $archive->addFile($file, "data/{$table}.ndjson");
                    $tables[$table] = $count;
                    $rows += $count;
                }

                if (($this->groups()[$group]['includes_organization'] ?? false) === true) {
                    $archive->addFromString('data/organization.json', json_encode(['name' => $organization->name, 'preferences' => $organization->preferences], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }
            }

            $archive->addFromString('manifest.json', json_encode([
                'app' => config('app.name'),
                'format' => 1,
                'organization_id' => $organization->id,
                'organization' => $organization->name,
                'created_at' => now()->toIso8601String(),
                'groups' => $run->groups,
                'tables' => $tables,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            $archive->close();
            $archive = null;

            $run->forceFill(['status' => 'completed', 'file_name' => $name, 'size_bytes' => (int) filesize($path), 'tables_count' => count($tables), 'rows_count' => $rows, 'finished_at' => now()])->save();
        } catch (Throwable $exception) {
            report($exception);

            if ($archive instanceof ZipArchive) {
                @$archive->close();
            }

            $run->forceFill(['status' => 'failed', 'error' => mb_substr($exception->getMessage(), 0, 500), 'finished_at' => now()])->save();
        } finally {
            foreach ($temporary as $file) {
                @unlink($file);
            }
        }

        if ($job) {
            $job->forceFill(['last_run_at' => now()])->save();
            $this->prune($job);
            $this->notify($job, $run->fresh());
        }
    }

    public function nextRun(BackupJob $job, ?CarbonInterface $from = null): ?CarbonInterface
    {
        if ($job->run_type !== 'scheduler') {
            return null;
        }

        $from ??= now();
        $next = $from->copy()->setTime((int) $job->hour, (int) $job->minute, 0);

        return match ($job->schedule_type) {
            'weekly' => $this->weekly($next, $from, (int) $job->day_of_week),
            'monthly' => $this->monthly($next, $from, (int) $job->day_of_month),
            default => $next->lte($from) ? $next->addDay() : $next,
        };
    }

    public function deleteFile(BackupRun $run): void
    {
        if ($run->file_name) {
            Storage::disk('local')->delete($run->relativePath());
        }
    }

    private function weekly(CarbonInterface $next, CarbonInterface $from, int $weekday): CarbonInterface
    {
        $next = $next->copy()->addDays(($weekday - $next->dayOfWeek + 7) % 7);

        return $next->lte($from) ? $next->addWeek() : $next;
    }

    private function monthly(CarbonInterface $next, CarbonInterface $from, int $day): CarbonInterface
    {
        $candidate = fn (CarbonInterface $month): CarbonInterface => $month->copy()->startOfMonth()->setTime($next->hour, $next->minute)->addDays(min(max($day, 1), $month->daysInMonth) - 1);
        $result = $candidate($from);

        return $result->lte($from) ? $candidate($from->copy()->addMonthNoOverflow()) : $result;
    }

    private function directory(int $organizationId): string
    {
        return config('backup.disk_path').'/'.$organizationId;
    }

    /** @param  array{0: string, 1: string}|null  $via */
    private function dump(string $table, ?array $via, int $organizationId, string $file): int
    {
        $handle = fopen($file, 'wb');
        $count = 0;
        $limit = (int) config('backup.max_rows_per_table');
        $query = DB::table($table);

        if ($via) {
            $query->join($via[0], "{$via[0]}.id", '=', "{$table}.{$via[1]}")->where("{$via[0]}.organization_id", $organizationId)->select("{$table}.*");
        } else {
            $query->where("{$table}.organization_id", $organizationId);
        }

        foreach ($query->cursor() as $row) {
            if (++$count > $limit) {
                throw new RuntimeException("Table {$table} is larger than the backup limit.");
            }

            fwrite($handle, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)."\n");
        }

        fclose($handle);

        return $count;
    }

    private function prune(BackupJob $job): void
    {
        BackupRun::query()->where('backup_job_id', $job->id)->where('status', 'completed')->latest('id')->get()->slice(max(1, (int) $job->keep_last))->each(function (BackupRun $old): void {
            $this->deleteFile($old);
            $old->delete();
        });
    }

    private function notify(BackupJob $job, BackupRun $run): void
    {
        if (! $job->email_to || ($job->email_only_errors && $run->status !== 'failed')) {
            return;
        }

        try {
            $line = $run->status === 'completed'
                ? "Backup \"{$run->job_name}\" completed: {$run->tables_count} tables, {$run->rows_count} rows, ".round($run->size_bytes / 1024).' KB.'
                : "Backup \"{$run->job_name}\" failed: {$run->error}";

            Mail::raw($line, fn ($message) => $message->to($job->email_to)->subject(config('app.name').' backup '.$run->status));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
