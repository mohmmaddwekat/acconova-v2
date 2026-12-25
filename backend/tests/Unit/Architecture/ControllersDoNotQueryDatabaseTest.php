<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Controllers receive requests and return responses; queries belong in
 * Services, ReadModels and Actions.
 *
 * Existing controllers that still call DB:: are listed in
 * controller-db-usage-baseline.json and may only reduce their usage.
 * Any other controller must not call DB:: at all.
 */
class ControllersDoNotQueryDatabaseTest extends TestCase
{
    public function test_controllers_do_not_add_direct_database_calls(): void
    {
        $baseline = json_decode(
            (string) file_get_contents(__DIR__.'/controller-db-usage-baseline.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $violations = [];

        foreach ($this->databaseCallsPerController() as $relativePath => $callCount) {
            $allowed = $baseline[$relativePath] ?? 0;

            if ($callCount > $allowed) {
                $violations[] = "{$relativePath} calls DB:: {$callCount} times (allowed {$allowed}); move the query into a Service, ReadModel or Action.";
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    /**
     * @return array<string, int> relative controller path => number of DB:: calls
     */
    private function databaseCallsPerController(): array
    {
        $root = dirname(__DIR__, 3);
        $counts = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator("{$root}/app/Http/Controllers", \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $callCount = preg_match_all('/\bDB::/', (string) file_get_contents($file->getPathname()));

            if ($callCount > 0) {
                $counts[str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1))] = $callCount;
            }
        }

        return $counts;
    }
}
