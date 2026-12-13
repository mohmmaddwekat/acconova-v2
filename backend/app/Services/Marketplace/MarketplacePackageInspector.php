<?php

namespace App\Services\Marketplace;

use ZipArchive;

/**
 * Reads a tool package (ZIP) without extracting it and decides whether it may enter the marketplace.
 * Nothing in a package is ever executed here: the checks are structural and static.
 */
final class MarketplacePackageInspector
{
    private const SOURCE_EXTENSIONS = ['js', 'jsx', 'ts', 'tsx', 'mjs', 'cjs', 'html'];

    /**
     * @return array{errors: list<string>, manifest: array<string, mixed>|null, sha256: string|null, size: int}
     */
    public function inspect(string $path): array
    {
        $size = (int) @filesize($path);
        $errors = [];

        if ($size <= 0) {
            return ['errors' => ['The file is empty or unreadable.'], 'manifest' => null, 'sha256' => null, 'size' => 0];
        }

        if ($size > (int) config('marketplace.max_package_bytes')) {
            return ['errors' => ['The package is larger than the allowed size.'], 'manifest' => null, 'sha256' => null, 'size' => $size];
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return ['errors' => ['The file is not a valid ZIP archive.'], 'manifest' => null, 'sha256' => null, 'size' => $size];
        }

        try {
            $names = $this->entryNames($zip, $errors);
            $raw = $zip->getFromName('manifest.json');
            $manifest = null;

            if ($raw === false) {
                $errors[] = 'manifest.json is missing at the root of the package.';
            } else {
                $decoded = json_decode($raw, true);

                if (! is_array($decoded)) {
                    $errors[] = 'manifest.json is not valid JSON.';
                } else {
                    $manifest = $this->normalizeManifest($decoded, $names, $errors);
                }
            }

            return [
                'errors' => $errors,
                'manifest' => $errors === [] ? $manifest : null,
                'sha256' => hash_file('sha256', $path) ?: null,
                'size' => $size,
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Static scan of the bundled sources for code that would break the sandbox.
     *
     * @return list<string> one "file: rule" line per violation
     */
    public function scanSources(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return ['archive: unreadable'];
        }

        $violations = [];

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) ($stat['name'] ?? '');
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

                if (! in_array($extension, self::SOURCE_EXTENSIONS, true) || ($stat['size'] ?? 0) > 5 * 1024 * 1024) {
                    continue;
                }

                $content = (string) $zip->getFromIndex($i);

                foreach ((array) config('marketplace.forbidden_patterns') as $rule => $pattern) {
                    if (preg_match($pattern, $content) === 1) {
                        $violations[] = $name.': '.$rule;
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return $violations;
    }

    /**
     * @param  list<string>  $errors
     * @return list<string>
     */
    private function entryNames(ZipArchive $zip, array &$errors): array
    {
        $names = [];
        $unpacked = 0;

        if ($zip->numFiles > (int) config('marketplace.max_entries')) {
            $errors[] = 'The package has too many files.';

            return $names;
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', (string) ($stat['name'] ?? ''));

            if ($name === '' || str_starts_with($name, '/') || str_contains($name, '../') || preg_match('/^[A-Za-z]:/', $name) === 1) {
                $errors[] = 'Unsafe file path in the package: '.$name;

                continue;
            }

            if (str_ends_with($name, '/')) {
                continue;
            }

            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if (in_array($extension, (array) config('marketplace.forbidden_extensions'), true)) {
                $errors[] = 'Files of type .'.$extension.' are not accepted: '.$name;
            }

            $unpacked += (int) ($stat['size'] ?? 0);
            $names[] = $name;
        }

        if ($unpacked > (int) config('marketplace.max_unpacked_bytes')) {
            $errors[] = 'The unpacked package is larger than the allowed size.';
        }

        return $names;
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  list<string>  $names
     * @param  list<string>  $errors
     * @return array<string, mixed>
     */
    private function normalizeManifest(array $manifest, array $names, array &$errors): array
    {
        $slug = (string) ($manifest['slug'] ?? '');
        $version = (string) ($manifest['version'] ?? '');
        $entrypoint = ltrim(str_replace('\\', '/', (string) ($manifest['entrypoint'] ?? '')), '/');
        $name = $this->localized($manifest['name'] ?? null);

        if (preg_match('/^[a-z0-9][a-z0-9-]{2,62}$/', $slug) !== 1) {
            $errors[] = 'manifest.slug must be 3-63 lowercase letters, digits or dashes.';
        }

        if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            $errors[] = 'manifest.version must look like 1.2.3.';
        }

        if ($name['en'] === '') {
            $errors[] = 'manifest.name is required.';
        }

        if ($entrypoint === '' || ! in_array($entrypoint, $names, true)) {
            $errors[] = 'manifest.entrypoint does not point to a file inside the package.';
        }

        $minVersion = (string) ($manifest['app_min_version'] ?? '0.0.0');

        if (preg_match('/^\d+\.\d+\.\d+$/', $minVersion) !== 1) {
            $errors[] = 'manifest.app_min_version must look like 3.8.0.';
        }

        $permissions = array_values(array_unique(array_map('strval', (array) ($manifest['permissions'] ?? []))));

        foreach (array_diff($permissions, (array) config('marketplace.permissions')) as $unknown) {
            $errors[] = 'Unknown permission requested: '.$unknown;
        }

        $systems = array_values(array_unique(array_map('strval', (array) ($manifest['systems'] ?? []))));

        if ($systems === [] || array_diff($systems, (array) config('marketplace.systems')) !== []) {
            $errors[] = 'manifest.systems must list at least one supported system.';
        }

        $features = [];

        foreach ((array) ($manifest['features'] ?? []) as $feature) {
            $key = (string) (is_array($feature) ? ($feature['key'] ?? '') : '');

            if (preg_match('/^[a-z0-9_]{2,40}$/', $key) !== 1 || isset($features[$key])) {
                $errors[] = 'Every feature needs a unique key of lowercase letters, digits or underscores.';

                continue;
            }

            $featureName = $this->localized($feature['name'] ?? null);
            $features[$key] = ['key' => $key, 'name' => $featureName['en'] === '' ? ['en' => $key, 'ar' => null] : $featureName];
        }

        if ($features === []) {
            $errors[] = 'manifest.features must declare at least one feature.';
        }

        $gates = [];

        foreach ((array) ($manifest['feature_gates'] ?? []) as $capability => $gate) {
            if (! array_key_exists((string) $capability, MarketplaceGatewayService::CAPABILITIES) || ! isset($features[(string) $gate])) {
                $errors[] = 'feature_gates must map a known capability to a declared feature: '.$capability;

                continue;
            }

            $gates[(string) $capability] = (string) $gate;
        }

        $placements = [];

        $positions = [];

        foreach ((array) ($manifest['placements'] ?? []) as $entry) {
            $slot = is_array($entry) ? ($entry['slot'] ?? null) : $entry;
            $position = is_array($entry) ? (string) ($entry['position'] ?? 'bottom') : 'bottom';

            if (! is_string($slot) || ! array_key_exists($slot, (array) config('marketplace.placements'))) {
                $errors[] = 'Unknown placement: '.(is_string($slot) ? $slot : 'invalid');

                continue;
            }

            if (! in_array($position, (array) config('marketplace.positions'), true)) {
                $errors[] = 'Unknown position for '.$slot.': '.$position;

                continue;
            }

            $placements[] = $slot;
            $positions[$slot] = $position;
        }

        $plans = [];

        foreach ((array) ($manifest['plans'] ?? []) as $plan) {
            $planKey = (string) (is_array($plan) ? ($plan['key'] ?? '') : '');
            $billing = (string) (is_array($plan) ? ($plan['billing_type'] ?? 'free') : '');
            $planFeatures = is_array($plan) ? array_values(array_map('strval', (array) ($plan['features'] ?? []))) : [];

            if (preg_match('/^[a-z0-9_-]{2,30}$/', $planKey) !== 1 || isset($plans[$planKey]) || ! in_array($billing, ['free', 'once', 'subscription'], true)) {
                $errors[] = 'Every plan needs a unique key and a billing_type of free, once or subscription.';

                continue;
            }

            if (array_diff($planFeatures, array_keys($features)) !== []) {
                $errors[] = 'Plan '.$planKey.' lists a feature the tool does not declare.';

                continue;
            }

            $planName = $this->localized($plan['name'] ?? null);
            $plans[$planKey] = [
                'key' => $planKey,
                'name' => $planName['en'] === '' ? ['en' => $planKey, 'ar' => null] : $planName,
                'billing_type' => $billing,
                'features' => $planFeatures,
                'monthly' => max(0, (float) ($plan['monthly'] ?? 0)),
                'yearly' => max(0, (float) ($plan['yearly'] ?? 0)),
                'once' => max(0, (float) ($plan['once'] ?? 0)),
                'trial_days' => max(0, min(90, (int) ($plan['trial_days'] ?? 0))),
            ];
        }

        $dependencies = array_map('strval', array_keys((array) ($manifest['dependencies'] ?? [])));

        return [
            'slug' => $slug,
            'name' => $name,
            'description' => $this->localized($manifest['description'] ?? null),
            'version' => $version,
            'entrypoint' => $entrypoint,
            'app_min_version' => $minVersion,
            'permissions' => $permissions,
            'systems' => $systems,
            'features' => array_values($features),
            'help' => ['en' => $this->help($manifest['help']['en'] ?? null), 'ar' => $this->help($manifest['help']['ar'] ?? null)],
            'changelog' => $this->localized(is_string($manifest['changelog'] ?? null) ? ['en' => $manifest['changelog']] : ($manifest['changelog'] ?? null)),
            'tests' => array_values(array_filter(array_map('strval', (array) ($manifest['tests'] ?? [])))),
            'dependencies' => $dependencies,
            'feature_gates' => $gates,
            'placements' => array_values(array_unique($placements)),
            'placement_positions' => $positions,
            'plans' => array_values($plans),
        ];
    }

    /**
     * Usage help the store and the tool page show: numbered steps, a glossary and questions with answers.
     *
     * @return array{steps: list<string>, terms: list<array{term: string, text: string}>, faq: list<array{q: string, a: string}>}
     */
    private function help(mixed $value): array
    {
        $value = is_array($value) ? $value : [];
        $clip = fn (mixed $text, int $max): string => mb_substr(trim(is_scalar($text) ? (string) $text : ''), 0, $max);

        return [
            'steps' => array_values(array_filter(array_map(fn ($step): string => $clip($step, 400), array_slice((array) ($value['steps'] ?? []), 0, 12)))),
            'terms' => array_values(array_filter(array_map(fn ($row): array => ['term' => $clip(is_array($row) ? ($row['term'] ?? '') : '', 80), 'text' => $clip(is_array($row) ? ($row['text'] ?? '') : '', 500)], array_slice((array) ($value['terms'] ?? []), 0, 20)), fn (array $row): bool => $row['term'] !== '' && $row['text'] !== '')),
            'faq' => array_values(array_filter(array_map(fn ($row): array => ['q' => $clip(is_array($row) ? ($row['q'] ?? '') : '', 200), 'a' => $clip(is_array($row) ? ($row['a'] ?? '') : '', 800)], array_slice((array) ($value['faq'] ?? []), 0, 15)), fn (array $row): bool => $row['q'] !== '' && $row['a'] !== '')),
        ];
    }

    /** @return array{en: string, ar: string|null} */
    private function localized(mixed $value): array
    {
        if (is_string($value)) {
            return ['en' => trim($value), 'ar' => null];
        }

        $value = is_array($value) ? $value : [];
        $arabic = trim((string) ($value['ar'] ?? ''));

        return ['en' => trim((string) ($value['en'] ?? '')), 'ar' => $arabic === '' ? null : $arabic];
    }
}
