<?php

namespace App\Services\Backup;

use App\Models\BackupRun;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Puts a backup ZIP back into the workspace it was made from. It only ever touches the tables of the groups the
 * owner picked, only this workspace's rows, and only inside one transaction that is rolled back on any error.
 */
final class WorkspaceRestoreService
{
    public function __construct(private readonly WorkspaceBackupService $backups) {}

    /**
     * Reads the ZIP without extracting it and checks it belongs to this workspace.
     *
     * @return array{created_at: string, groups: list<string>, tables: array<string, int>, rows: int}
     */
    public function inspect(string $zipPath, Organization $organization): array
    {
        $zip = $this->open($zipPath);

        try {
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);

            if (! is_array($manifest) || ($manifest['format'] ?? null) !== 1 || ! isset($manifest['tables'])) {
                throw new RuntimeException('not_a_backup');
            }

            if ((int) ($manifest['organization_id'] ?? 0) !== $organization->id) {
                throw new RuntimeException('other_workspace');
            }

            $known = $this->backups->tablesFor(array_keys($this->backups->groups()));
            $tables = [];

            foreach ((array) $manifest['tables'] as $table => $rows) {
                if (array_key_exists($table, $known) && $zip->locateName("data/{$table}.ndjson") !== false) {
                    $tables[$table] = (int) $rows;
                }
            }

            return [
                'created_at' => (string) ($manifest['created_at'] ?? ''),
                'groups' => $this->backups->validGroups((array) ($manifest['groups'] ?? [])),
                'tables' => $tables,
                'rows' => array_sum($tables),
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  list<string>  $groups
     */
    public function restore(BackupRun $run, string $zipPath, array $groups, ?int $userId): void
    {
        if ($run->fresh()?->status !== 'running') {
            return;
        }

        @set_time_limit(0);

        $organization = Organization::query()->findOrFail($run->organization_id);
        $zip = null;
        $foreignKeys = $this->foreignKeysSwitch();

        try {
            $summary = $this->inspect($zipPath, $organization);
            $wanted = $this->backups->tablesFor(array_values(array_intersect($groups, $summary['groups'])));
            $skip = (array) config('backup.restore_skip');
            $tables = array_filter($wanted, fn ($via, string $table): bool => isset($summary['tables'][$table]) && ! in_array($table, $skip, true), ARRAY_FILTER_USE_BOTH);

            if ($tables === []) {
                throw new RuntimeException('Nothing to restore from the chosen groups.');
            }

            $safety = $this->backups->startAdhoc($organization->id, array_values(array_intersect($groups, $summary['groups'])), $userId, 'safety', 'Before restore');
            $this->backups->execute($safety);

            if ($safety->fresh()->status !== 'completed') {
                throw new RuntimeException('The safety backup failed, so nothing was restored.');
            }

            $zip = $this->open($zipPath);
            $this->check($zip, $tables, $organization->id);

            $foreignKeys(false);
            $rows = 0;

            $selected = array_values(array_intersect($groups, $summary['groups']));

            DB::transaction(function () use ($zip, $tables, $organization, $selected, &$rows): void {
                foreach ($tables as $table => $via) {
                    if ($via) {
                        DB::table($table)->whereIn($via[1], DB::table($via[0])->where('organization_id', $organization->id)->select('id'))->delete();
                    }
                }

                foreach ($tables as $table => $via) {
                    if (! $via) {
                        DB::table($table)->where('organization_id', $organization->id)->delete();
                    }
                }

                foreach ($tables as $table => $via) {
                    $rows += $this->load($zip, $table);
                }

                if (in_array('settings', $selected, true)) {
                    $this->restoreOrganization($zip, $organization);
                }
            });

            $run->forceFill(['status' => 'completed', 'tables_count' => count($tables), 'rows_count' => $rows, 'groups' => $selected, 'finished_at' => now()])->save();
        } catch (Throwable $exception) {
            report($exception);
            $run->forceFill(['status' => 'failed', 'error' => mb_substr($exception->getMessage(), 0, 500), 'finished_at' => now()])->save();
        } finally {
            if ($zip instanceof ZipArchive) {
                @$zip->close();
            }

            $foreignKeys(true);
        }

        BackupRun::query()->where('organization_id', $run->organization_id)->where('run_type', 'safety')->where('status', 'completed')->latest('id')->get()->slice(3)->each(function (BackupRun $old): void {
            $this->backups->deleteFile($old);
            $old->delete();
        });
    }

    private function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('not_a_backup');
        }

        $limit = (int) config('backup.max_restore_uncompressed_mb') * 1048576;
        $total = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);
            $name = (string) $entry['name'];

            if ($name !== 'manifest.json' && $name !== 'data/organization.json' && ! preg_match('#^data/[a-z0-9_]+\.ndjson$#', $name)) {
                $zip->close();

                throw new RuntimeException('not_a_backup');
            }

            $total += (int) $entry['size'];
        }

        if ($total > $limit) {
            $zip->close();

            throw new RuntimeException('too_large');
        }

        return $zip;
    }

    /** Reads every row once before anything is deleted, so a damaged or foreign file is refused untouched. */
    private function check(ZipArchive $zip, array $tables, int $organizationId): void
    {
        foreach ($tables as $table => $via) {
            foreach ($this->lines($zip, $table) as $row) {
                if (! $via && (int) ($row['organization_id'] ?? 0) !== $organizationId) {
                    throw new RuntimeException("The file holds rows of another workspace in {$table}.");
                }
            }
        }
    }

    private function load(ZipArchive $zip, string $table): int
    {
        $columns = array_flip(Schema::getColumnListing($table));
        $batch = [];
        $count = 0;

        foreach ($this->lines($zip, $table) as $row) {
            $batch[] = array_intersect_key($row, $columns);
            $count++;

            if (count($batch) >= 400) {
                $this->insert($table, $batch);
                $batch = [];
            }
        }

        $this->insert($table, $batch);

        return $count;
    }

    /** @param  list<array<string, mixed>>  $batch */
    private function insert(string $table, array $batch): void
    {
        if ($batch === []) {
            return;
        }

        $keys = array_keys($batch[0]);

        DB::table($table)->insert(array_map(fn (array $row): array => array_replace(array_fill_keys($keys, null), $row), $batch));
    }

    /** @return \Generator<int, array<string, mixed>> */
    private function lines(ZipArchive $zip, string $table): \Generator
    {
        $stream = $zip->getStream("data/{$table}.ndjson");

        if (! is_resource($stream)) {
            throw new RuntimeException("Missing data for {$table}.");
        }

        try {
            while (($line = fgets($stream)) !== false) {
                $line = trim($line);

                if ($line === '') {
                    continue;
                }

                $row = json_decode($line, true);

                if (! is_array($row)) {
                    throw new RuntimeException("Damaged data in {$table}.");
                }

                yield $row;
            }
        } finally {
            fclose($stream);
        }
    }

    private function restoreOrganization(ZipArchive $zip, Organization $organization): void
    {
        $data = json_decode((string) $zip->getFromName('data/organization.json'), true);

        if (is_array($data) && isset($data['name']) && is_array($data['preferences'] ?? null)) {
            $organization->forceFill(['name' => (string) $data['name'], 'preferences' => $data['preferences']])->save();
        }
    }

    /** @return \Closure(bool): void */
    private function foreignKeysSwitch(): \Closure
    {
        $driver = DB::connection()->getDriverName();

        return function (bool $on) use ($driver): void {
            if ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = '.($on ? 'ON' : 'OFF'));
            } elseif ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('SET FOREIGN_KEY_CHECKS='.($on ? '1' : '0'));
            }
        };
    }
}
