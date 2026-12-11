<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceRelease;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Edits a release's files from the admin panel. Nothing is changed in place: the edit builds a new package with the
 * changed files and goes through the same upload path (inspection, version rules, checks) as a ZIP from disk, so an
 * edited release is a new draft version and the old one stays untouched for rollback.
 */
final class MarketplaceReleaseEditor
{
    /** Files that can be viewed and edited as text. */
    public const TEXT_EXTENSIONS = ['js', 'jsx', 'ts', 'tsx', 'mjs', 'css', 'json', 'html', 'md', 'txt', 'svg'];

    private const MAX_FILE_BYTES = 524288;

    public function __construct(private readonly MarketplaceReleaseService $releases) {}

    /** @return list<array{path: string, size: int, editable: bool}> */
    public function files(MarketplaceRelease $release): array
    {
        $zip = $this->open($release);
        $files = [];

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);

                if ($stat === false || str_ends_with($stat['name'], '/')) {
                    continue;
                }

                $files[] = ['path' => $stat['name'], 'size' => (int) $stat['size'], 'editable' => $this->isEditable($stat['name']) && $stat['size'] <= self::MAX_FILE_BYTES];
            }
        } finally {
            $zip->close();
        }

        usort($files, fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

        return $files;
    }

    public function read(MarketplaceRelease $release, string $path): string
    {
        $this->assertSafePath($path);
        $zip = $this->open($release);

        try {
            $body = $zip->getFromName($path);
        } finally {
            $zip->close();
        }

        if ($body === false || ! $this->isEditable($path) || strlen($body) > self::MAX_FILE_BYTES) {
            throw ValidationException::withMessages(['path' => ['This file cannot be opened as text.']]);
        }

        return $body;
    }

    /**
     * @param  array<string, string|null>  $changes  path => new content, or null to delete the file
     */
    public function saveAsNewVersion(MarketplaceRelease $release, array $changes, ?string $version): MarketplaceRelease
    {
        if ($changes === []) {
            throw ValidationException::withMessages(['changes' => ['Nothing was changed.']]);
        }

        foreach ($changes as $path => $content) {
            $this->assertSafePath((string) $path);

            if ($content !== null && (! $this->isEditable((string) $path) || strlen($content) > self::MAX_FILE_BYTES)) {
                throw ValidationException::withMessages(['changes' => ["{$path} is not a text file this editor can save."]]);
            }
        }

        $tool = $release->tool;
        $version ??= $this->nextVersion($release);
        $source = $this->open($release);
        $temp = tempnam(sys_get_temp_dir(), 'mkt');
        $target = new ZipArchive;
        $target->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        try {
            for ($i = 0; $i < $source->numFiles; $i++) {
                $name = (string) $source->getNameIndex($i);

                if (str_ends_with($name, '/') || array_key_exists($name, $changes) || $name === 'manifest.json') {
                    continue;
                }

                $target->addFromString($name, (string) $source->getFromIndex($i));
            }

            foreach ($changes as $path => $content) {
                if ($content !== null && $path !== 'manifest.json') {
                    $target->addFromString((string) $path, $content);
                }
            }

            $manifestText = array_key_exists('manifest.json', $changes) ? $changes['manifest.json'] : $source->getFromName('manifest.json');
            $manifest = is_string($manifestText) ? json_decode($manifestText, true) : null;

            if (! is_array($manifest)) {
                throw ValidationException::withMessages(['changes' => ['manifest.json must stay valid JSON.']]);
            }

            $manifest['version'] = $version;
            $target->addFromString('manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } finally {
            $source->close();
            $target->close();
        }

        $upload = new UploadedFile($temp, $tool->slug.'-'.$version.'.zip', 'application/zip', null, true);

        try {
            return $this->releases->createFromUpload($tool, $upload);
        } finally {
            @unlink($temp);
        }
    }

    private function nextVersion(MarketplaceRelease $release): string
    {
        $highest = (string) $release->tool->releases()->pluck('version')->sortBy(fn (string $v) => $v, SORT_NATURAL)->last();
        $parts = array_pad(array_map('intval', explode('.', $highest !== '' ? $highest : '1.0.0')), 3, 0);

        return $parts[0].'.'.$parts[1].'.'.($parts[2] + 1);
    }

    private function open(MarketplaceRelease $release): ZipArchive
    {
        $zip = new ZipArchive;
        $file = Storage::disk('local')->path($release->package_path);

        if (! is_file($file) || $zip->open($file) !== true) {
            throw ValidationException::withMessages(['release' => ['The package file is missing.']]);
        }

        return $zip;
    }

    private function isEditable(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::TEXT_EXTENSIONS, true);
    }

    private function assertSafePath(string $path): void
    {
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '..') || str_contains($path, '\\') || strlen($path) > 200) {
            throw ValidationException::withMessages(['path' => ['Invalid file path.']]);
        }
    }
}
