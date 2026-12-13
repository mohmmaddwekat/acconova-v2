<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceFeature;
use App\Models\MarketplacePlan;
use App\Models\MarketplaceRelease;
use App\Models\MarketplaceTool;
use App\Models\User;
use App\Services\Platform\PlatformAudit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Upload -> checks -> sign-off -> publish -> rollback. A candidate release never changes the live one:
 * customers keep running the live version until a release passes everything and is published.
 */
final class MarketplaceReleaseService
{
    public function __construct(
        private readonly MarketplacePackageInspector $inspector,
        private readonly MarketplaceMalwareScanner $scanner,
    ) {}

    /**
     * Stores an uploaded package as a draft release. Without a tool, a new private tool is created from the manifest.
     */
    public function createFromUpload(?MarketplaceTool $tool, UploadedFile $file): MarketplaceRelease
    {
        $inspection = $this->inspector->inspect((string) $file->getRealPath());

        if ($inspection['errors'] !== [] || $inspection['manifest'] === null) {
            throw ValidationException::withMessages(['package' => $inspection['errors']]);
        }

        $manifest = $inspection['manifest'];

        if ($tool !== null && $manifest['slug'] !== $tool->slug) {
            throw ValidationException::withMessages(['package' => ['The package slug does not match this tool.']]);
        }

        if ($tool === null && MarketplaceTool::query()->where('slug', $manifest['slug'])->exists()) {
            throw ValidationException::withMessages(['package' => ['A tool with this slug already exists. Upload a new version from its page.']]);
        }

        if ($tool !== null) {
            $highest = $tool->releases()->pluck('version')->sortBy(fn (string $v) => $v, SORT_NATURAL)->last();

            if ($highest !== null && version_compare($manifest['version'], $highest, '<=')) {
                throw ValidationException::withMessages(['package' => ['The version must be higher than '.$highest.'.']]);
            }
        }

        return DB::transaction(function () use ($tool, $file, $manifest, $inspection): MarketplaceRelease {
            $tool ??= $this->createTool($manifest);

            $this->addMissingFeatures($tool, $manifest);
            $this->applySuggestions($tool, $manifest);

            $path = $file->storeAs('marketplace/'.$tool->id, $manifest['version'].'.zip', 'local');

            return $tool->releases()->create([
                'version' => $manifest['version'],
                'status' => 'draft',
                'package_path' => (string) $path,
                'package_name' => $file->getClientOriginalName(),
                'package_size' => $inspection['size'],
                'package_sha256' => (string) $inspection['sha256'],
                'manifest' => $manifest,
            ]);
        });
    }

    /** Runs the automated checks and recomputes the release status. */
    public function runChecks(MarketplaceRelease $release): MarketplaceRelease
    {
        $path = Storage::disk('local')->path($release->package_path);
        $manifest = (array) $release->manifest;
        $checks = [];

        $inspection = is_file($path) ? $this->inspector->inspect($path) : ['errors' => ['The package file is missing.'], 'sha256' => null];
        $intact = $inspection['sha256'] === $release->package_sha256;

        $checks['pkg'] = $this->result(
            $inspection['errors'] === [] && $intact,
            $inspection['errors'] === [] && $intact ? 'Package structure and manifest are valid.' : implode(' ', $inspection['errors'] ?: ['The package changed after upload.']),
        );

        $unknown = array_values(array_diff((array) ($manifest['dependencies'] ?? []), (array) config('marketplace.allowed_dependencies')));
        $checks['dep'] = $this->result($unknown === [], $unknown === [] ? 'Only approved dependencies are used.' : 'Dependencies not allowed: '.implode(', ', $unknown));

        $violations = is_file($path) ? $this->inspector->scanSources($path) : ['archive: missing'];
        $checks['iso'] = $this->result($violations === [], $violations === [] ? 'No sandbox-breaking code found.' : implode('; ', array_slice($violations, 0, 5)));

        $checks['av'] = is_file($path) ? $this->scanner->scan($path) : ['status' => 'failed', 'detail' => 'The package file is missing.'];

        $compatible = version_compare((string) ($manifest['app_min_version'] ?? '0.0.0'), (string) config('marketplace.app_version'), '<=');
        $checks['inst'] = $this->result($compatible, $compatible ? 'Compatible with the current app version.' : 'Requires app version '.($manifest['app_min_version'] ?? '?').' or newer.');

        $checks['func'] = $release->functional_approved_at === null
            ? ['status' => 'pending', 'detail' => 'Sandbox functional sign-off by an administrator is required.']
            : ['status' => 'passed', 'detail' => 'Functional sign-off recorded.'];

        $checks['perm'] = $release->permissions_approved_at === null
            ? ['status' => 'pending', 'detail' => 'Requires approval by a platform administrator.']
            : ['status' => 'passed', 'detail' => 'Declared permissions approved.'];

        $release->checks = $checks;
        $release->status = $this->statusFor($release->checks, $release->status);
        $release->save();

        PlatformAudit::record('marketplace.checks', $release->tool->slug.' v'.$release->version, ['status' => $release->status]);

        return $release;
    }

    public function approvePermissions(MarketplaceRelease $release, User $admin): MarketplaceRelease
    {
        return $this->signOff($release, $admin, 'permissions');
    }

    public function approveFunctional(MarketplaceRelease $release, User $admin): MarketplaceRelease
    {
        return $this->signOff($release, $admin, 'functional');
    }

    public function publish(MarketplaceRelease $release, string $notes): MarketplaceRelease
    {
        $notes = trim($notes);

        if (mb_strlen($notes) < 10) {
            throw ValidationException::withMessages(['notes' => ['Release notes (at least 10 characters) are required.']]);
        }

        $release->refresh();

        if ($release->status !== 'ready') {
            throw ValidationException::withMessages(['release' => ['Every check must pass and be signed off before publishing.']]);
        }

        $tool = $release->tool;

        if ($tool->plans()->count() === 0) {
            throw ValidationException::withMessages(['release' => ['Set up pricing before publishing.']]);
        }

        DB::transaction(function () use ($release, $tool, $notes): void {
            $tool->releases()->where('status', 'live')->update(['status' => 'previous']);

            $release->forceFill(['status' => 'live', 'notes' => $notes, 'published_at' => now()])->save();
            $tool->forceFill(['live_release_id' => $release->id, 'visibility' => 'public'])->save();
        });

        PlatformAudit::record('marketplace.published', $tool->slug.' v'.$release->version);

        return $release;
    }

    /** Puts the most recent previous release back live and takes the current one off. */
    public function rollback(MarketplaceTool $tool): MarketplaceRelease
    {
        $current = $tool->releases()->where('status', 'live')->first();
        $previous = $tool->releases()->where('status', 'previous')->orderByDesc('published_at')->first();

        if ($current === null || $previous === null) {
            throw ValidationException::withMessages(['release' => ['There is no earlier release to roll back to.']]);
        }

        DB::transaction(function () use ($tool, $current, $previous): void {
            $current->forceFill(['status' => 'rolled_back'])->save();
            $previous->forceFill(['status' => 'live'])->save();
            $tool->forceFill(['live_release_id' => $previous->id])->save();
        });

        PlatformAudit::record('marketplace.rollback', $tool->slug.' v'.$current->version.' -> v'.$previous->version);

        return $previous;
    }

    /** @param  array<string, mixed>  $manifest */
    private function createTool(array $manifest): MarketplaceTool
    {
        $tool = MarketplaceTool::query()->create([
            'slug' => $manifest['slug'],
            'name_en' => $manifest['name']['en'],
            'name_ar' => $manifest['name']['ar'],
            'description_en' => mb_substr((string) $manifest['description']['en'], 0, 160),
            'description_ar' => $manifest['description']['ar'] === null ? null : mb_substr((string) $manifest['description']['ar'], 0, 160),
            'systems' => $manifest['systems'],
            'permissions' => $manifest['permissions'],
            'visibility' => 'private',
        ]);

        $this->addMissingFeatures($tool, $manifest);

        return $tool;
    }

    /**
     * Turns the tool's suggestions into editable defaults: plans it declares are added when missing (never overwriting
     * the administrator's edits), a tool with no plans at all gets a free plan with every feature, and places are
     * suggested only while the administrator has not chosen any.
     *
     * @param  array<string, mixed>  $manifest
     */
    private function applySuggestions(MarketplaceTool $tool, array $manifest): void
    {
        $sort = (int) $tool->plans()->max('sort');
        $declared = (array) ($manifest['plans'] ?? []);

        foreach ($declared as $plan) {
            if ($tool->plans()->where('key', $plan['key'])->exists()) {
                continue;
            }

            $subscription = $plan['billing_type'] === 'subscription';

            $tool->plans()->create([
                'key' => $plan['key'],
                'name_en' => $plan['name']['en'],
                'name_ar' => $plan['name']['ar'],
                'billing_type' => $plan['billing_type'],
                'monthly_minor' => $subscription ? (int) round($plan['monthly'] * 100) : 0,
                'yearly_minor' => $subscription ? (int) round($plan['yearly'] * 100) : 0,
                'once_minor' => $plan['billing_type'] === 'once' ? (int) round($plan['once'] * 100) : 0,
                'trial_days' => $subscription ? $plan['trial_days'] : 0,
                'feature_keys' => $plan['features'],
                'sort' => ++$sort,
            ]);
        }

        if ($tool->plans()->count() === 0) {
            MarketplacePlan::query()->create([
                'marketplace_tool_id' => $tool->id,
                'key' => 'free',
                'name_en' => 'Free',
                'name_ar' => 'مجاني',
                'billing_type' => 'free',
                'feature_keys' => array_column($manifest['features'], 'key'),
                'sort' => 0,
            ]);
        }

        if ($tool->placementRules() === [] && ($manifest['placement_positions'] ?? []) !== []) {
            $tool->forceFill(['enabled_placements' => collect($manifest['placement_positions'])->map(fn (string $position, string $slot): array => ['slot' => $slot, 'position' => $position])->values()->all()])->save();
        }
    }

    /** @param  array<string, mixed>  $manifest */
    private function addMissingFeatures(MarketplaceTool $tool, array $manifest): void
    {
        $existing = $tool->features()->pluck('key')->all();
        $sort = (int) $tool->features()->max('sort');

        foreach ($manifest['features'] as $feature) {
            if (in_array($feature['key'], $existing, true)) {
                continue;
            }

            MarketplaceFeature::query()->create([
                'marketplace_tool_id' => $tool->id,
                'key' => $feature['key'],
                'name_en' => $feature['name']['en'],
                'name_ar' => $feature['name']['ar'],
                'sort' => ++$sort,
            ]);
        }
    }

    private function signOff(MarketplaceRelease $release, User $admin, string $gate): MarketplaceRelease
    {
        if ($release->checks === null) {
            throw ValidationException::withMessages(['release' => ['Run the checks first.']]);
        }

        foreach (MarketplaceRelease::AUTOMATED_CHECKS as $key) {
            if (($release->checks[$key]['status'] ?? null) !== 'passed') {
                throw ValidationException::withMessages(['release' => ['Fix the failed checks before signing off.']]);
            }
        }

        if ($gate === 'functional' && $release->previewed_at === null) {
            throw ValidationException::withMessages(['release' => ['Try the tool in the preview before signing off its functions.']]);
        }

        if (($release->checks['av']['status'] ?? null) === 'failed') {
            throw ValidationException::withMessages(['release' => ['The antivirus scan flagged this package.']]);
        }

        $release->forceFill([
            $gate.'_approved_at' => now(),
            $gate.'_approved_by' => $admin->id,
        ])->save();

        PlatformAudit::record('marketplace.'.$gate.'_approved', $release->tool->slug.' v'.$release->version);

        return $this->runChecks($release);
    }

    /** @return array{status: string, detail: string} */
    private function result(bool $passed, string $detail): array
    {
        return ['status' => $passed ? 'passed' : 'failed', 'detail' => $detail];
    }

    /** @param  array<string, array{status: string}>  $checks */
    private function statusFor(array $checks, string $current): string
    {
        if (in_array($current, ['live', 'previous', 'rolled_back'], true)) {
            return $current;
        }

        foreach ([...MarketplaceRelease::AUTOMATED_CHECKS, 'av'] as $key) {
            if (($checks[$key]['status'] ?? 'pending') === 'failed') {
                return 'failed';
            }
        }

        foreach (['func', 'perm'] as $key) {
            if (($checks[$key]['status'] ?? 'pending') !== 'passed') {
                return 'awaiting';
            }
        }

        return 'ready';
    }
}
