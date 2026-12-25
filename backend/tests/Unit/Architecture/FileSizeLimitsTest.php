<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Keeps files small enough to read in one sitting.
 *
 * Oversized files that already existed are listed in oversized-files-baseline.json
 * and may only get smaller. Any new file must stay under the limit.
 * When you split a file below the limit, delete its entry from the baseline.
 */
class FileSizeLimitsTest extends TestCase
{
    private const MAX_PHP_LINES = 600;

    private const MAX_FRONTEND_LINES = 800;

    public function test_no_new_file_exceeds_the_size_limit(): void
    {
        $baseline = $this->loadBaseline();
        $violations = [];

        foreach ($this->sourceFiles() as $relativePath => $lineCount) {
            if ($lineCount <= $this->limitFor($relativePath)) {
                continue;
            }

            if (! isset($baseline[$relativePath])) {
                $violations[] = "{$relativePath} has {$lineCount} lines; split it into smaller, single-purpose files.";
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    public function test_oversized_files_never_grow(): void
    {
        $actual = $this->sourceFiles();
        $violations = [];

        foreach ($this->loadBaseline() as $relativePath => $allowedLines) {
            $lineCount = $actual[$relativePath] ?? null;

            if ($lineCount !== null && $lineCount > $allowedLines) {
                $violations[] = "{$relativePath} grew from {$allowedLines} to {$lineCount} lines; extract new code into its own file instead.";
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    public function test_baseline_has_no_stale_entries(): void
    {
        $actual = $this->sourceFiles();
        $stale = [];

        foreach (array_keys($this->loadBaseline()) as $relativePath) {
            $lineCount = $actual[$relativePath] ?? null;

            if ($lineCount === null || $lineCount <= $this->limitFor($relativePath)) {
                $stale[] = "{$relativePath} is now within the limit or removed; delete it from oversized-files-baseline.json.";
            }
        }

        $this->assertSame([], $stale, implode("\n", $stale));
    }

    /**
     * @return array<string, int> relative path => line count
     */
    private function sourceFiles(): array
    {
        $root = dirname(__DIR__, 3);
        $files = [];

        foreach (['app' => ['php'], 'resources/js' => ['ts', 'tsx', 'js', 'jsx']] as $directory => $extensions) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator("{$root}/{$directory}", \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if (! in_array($file->getExtension(), $extensions, true)) {
                    continue;
                }

                $relativePath = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

                if (str_contains($relativePath, '/locales/')) {
                    continue;
                }

                $files[$relativePath] = substr_count((string) file_get_contents($file->getPathname()), "\n") + 1;
            }
        }

        return $files;
    }

    private function limitFor(string $relativePath): int
    {
        return str_ends_with($relativePath, '.php') ? self::MAX_PHP_LINES : self::MAX_FRONTEND_LINES;
    }

    /**
     * @return array<string, int>
     */
    private function loadBaseline(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/oversized-files-baseline.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
