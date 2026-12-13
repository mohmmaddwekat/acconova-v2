<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\MarketplaceInstallation;
use App\Models\MarketplacePlan;
use App\Models\MarketplaceRelease;
use App\Models\MarketplaceTool;
use App\Models\Organization;
use App\Services\Marketplace\MarketplaceInstallService;
use App\Services\Marketplace\MarketplacePreviewService;
use App\Services\Marketplace\MarketplaceReleaseEditor;
use App\Services\Marketplace\MarketplaceReleaseService;
use App\Services\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PlatformMarketplaceController extends Controller
{
    public function __construct(
        private readonly MarketplaceReleaseService $releases,
        private readonly MarketplaceInstallService $installs,
        private readonly MarketplacePreviewService $previews,
        private readonly MarketplaceReleaseEditor $editor,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Marketplace', [
            'adminEmail' => (string) $request->user()->email,
            'tools' => $this->toolRows(),
            'pending' => $this->pendingRows(),
            'options' => $this->options(),
        ]);
    }

    public function tool(Request $request, MarketplaceTool $tool): Response
    {
        return Inertia::render('Admin/MarketplaceTool', [
            'adminEmail' => (string) $request->user()->email,
            'tools' => $this->toolRows(),
            'toolId' => $tool->id,
            'options' => $this->options(),
        ]);
    }

    /** The developer handbook: everything a person (or an AI assistant) needs to write a tool that passes review. */
    public function guide(Request $request): Response
    {
        return Inertia::render('Admin/MarketplaceGuide', [
            'adminEmail' => (string) $request->user()->email,
            'placements' => config('marketplace.placements'),
            'positions' => config('marketplace.positions'),
        ]);
    }

    /** A minimal tool that already passes every check, to start a new tool from. */
    public function starter(): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'tool');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('manifest.json', (string) json_encode([
            'slug' => 'my-first-tool',
            'name' => ['en' => 'My first tool', 'ar' => 'أداتي الأولى'],
            'description' => ['en' => 'Shows open invoices.', 'ar' => 'تعرض الفواتير المفتوحة.'],
            'version' => '1.0.0',
            'entrypoint' => 'dist/index.js',
            'app_min_version' => '3.8.0',
            'systems' => ['ais'],
            'permissions' => ['read_invoices'],
            'features' => [['key' => 'basic', 'name' => ['en' => 'Basic view', 'ar' => 'العرض الأساسي']]],
            'feature_gates' => ['invoices.list' => 'basic'],
            'plans' => [['key' => 'free', 'name' => ['en' => 'Free', 'ar' => 'مجاني'], 'billing_type' => 'free', 'features' => ['basic']]],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('dist/index.js', (string) file_get_contents(resource_path('marketplace/starter-index.js')));
        $zip->close();

        return response()->download($path, 'acconova-tool-starter.zip')->deleteFileAfterSend(true);
    }

    public function editorPage(Request $request, MarketplaceRelease $release): Response
    {
        return Inertia::render('Admin/MarketplaceEditor', [
            'adminEmail' => (string) $request->user()->email,
            'release' => ['id' => $release->id, 'version' => $release->version, 'tool_id' => $release->marketplace_tool_id, 'tool_name' => $release->tool->name_en],
            'files' => $this->editor->files($release),
        ]);
    }

    /** @return array{systems: mixed, currencies: mixed, permissions: mixed, placements: mixed, accountPlans: list<array{key: string, name: string}>} */
    private function options(): array
    {
        return [
            'systems' => config('marketplace.systems'),
            'currencies' => config('marketplace.currencies'),
            'permissions' => config('marketplace.permissions'),
            'placements' => config('marketplace.placements'),
            'positions' => config('marketplace.positions'),
            'accountPlans' => collect((array) config('billing.plans'))->map(fn (array $plan, string $key): array => ['key' => $key, 'name' => (string) ($plan['name_en'] ?? $key)])->values()->all(),
        ];
    }

    /** Upload a ZIP: a new tool, or a new version of the tool given in the path. */
    public function upload(Request $request, ?MarketplaceTool $tool = null): JsonResponse
    {
        $request->validate(['package' => ['required', 'file', 'max:'.(int) (config('marketplace.max_package_bytes') / 1024)]]);

        $release = $this->releases->createFromUpload($tool, $request->file('package'));
        $this->releases->runChecks($release);

        PlatformAudit::record('marketplace.uploaded', $release->tool->slug.' v'.$release->version);

        return response()->json(['ok' => true, 'tools' => $this->toolRows(), 'tool_id' => $release->marketplace_tool_id], 201);
    }

    public function update(Request $request, MarketplaceTool $tool): JsonResponse
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'description_en' => ['nullable', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string', 'max:255'],
            'systems' => ['required', 'array', 'min:1'],
            'systems.*' => ['string', Rule::in(config('marketplace.systems'))],
            'currency' => ['required', Rule::in(config('marketplace.currencies'))],
            'license_scope' => ['required', Rule::in(['workspace', 'user'])],
            'visibility' => ['required', Rule::in(['public', 'private'])],
            'access' => ['sometimes', Rule::in(['everyone', 'selected', 'plans'])],
            'allowed_account_plans' => ['sometimes', 'array'],
            'allowed_account_plans.*' => ['string', Rule::in(array_keys((array) config('billing.plans')))],
            'enabled_placements' => ['sometimes', 'array'],
            'enabled_placements.*.slot' => ['required', Rule::in(array_keys((array) config('marketplace.placements')))],
            'enabled_placements.*.position' => ['required', Rule::in((array) config('marketplace.positions'))],
            'organization_ids' => ['array', 'max:500'],
            'organization_ids.*' => ['integer', 'exists:organizations,id'],
            'plans' => ['required', 'array', 'min:1', 'max:8'],
            'plans.*.key' => ['required', 'string', 'regex:/^[a-z0-9_]{2,40}$/', 'distinct'],
            'plans.*.name_en' => ['required', 'string', 'max:80'],
            'plans.*.name_ar' => ['nullable', 'string', 'max:80'],
            'plans.*.billing_type' => ['required', Rule::in(MarketplacePlan::BILLING_TYPES)],
            'plans.*.monthly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'plans.*.yearly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'plans.*.once' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'plans.*.trial_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'plans.*.feature_keys' => ['array'],
            'plans.*.feature_keys.*' => ['string'],
        ]);

        $featureKeys = $tool->features()->pluck('key')->all();

        foreach ($data['plans'] as $index => $plan) {
            if (array_diff($plan['feature_keys'] ?? [], $featureKeys) !== []) {
                throw ValidationException::withMessages(["plans.$index.feature_keys" => ['Unknown feature.']]);
            }

            $minor = fn (string $field): int => (int) round(((float) ($plan[$field] ?? 0)) * 100);

            if ($plan['billing_type'] === 'subscription' && $minor('monthly') === 0 && $minor('yearly') === 0) {
                throw ValidationException::withMessages(["plans.$index.monthly" => ['A subscription plan needs a monthly or yearly price.']]);
            }

            if ($plan['billing_type'] === 'once' && $minor('once') === 0) {
                throw ValidationException::withMessages(["plans.$index.once" => ['A one-time plan needs a price.']]);
            }
        }

        $incoming = array_column($data['plans'], 'key');
        $inUse = MarketplaceInstallation::query()->where('marketplace_tool_id', $tool->id)->whereNotNull('plan_key')->pluck('plan_key')->unique()->all();

        if (array_diff($inUse, $incoming) !== []) {
            throw ValidationException::withMessages(['plans' => ['A plan that workspaces are using cannot be removed.']]);
        }

        if (($data['access'] ?? $tool->access) === 'plans' && ($data['allowed_account_plans'] ?? (array) $tool->allowed_account_plans) === []) {
            throw ValidationException::withMessages(['allowed_account_plans' => ['Pick at least one subscription plan.']]);
        }

        if ($data['visibility'] === 'public' && $tool->live_release_id === null) {
            throw ValidationException::withMessages(['visibility' => ['Publish a release before making the tool public.']]);
        }

        DB::transaction(function () use ($tool, $data): void {
            $tool->update(collect($data)->except(['plans', 'organization_ids'])->all());
            $tool->allowedOrganizations()->sync(($data['access'] ?? $tool->access) === 'selected' ? ($data['organization_ids'] ?? []) : []);

            $tool->plans()->whereNotIn('key', array_column($data['plans'], 'key'))->delete();

            foreach (array_values($data['plans']) as $sort => $plan) {

                $sub = $plan['billing_type'] === 'subscription';

                $tool->plans()->updateOrCreate(['key' => $plan['key']], [
                    'name_en' => $plan['name_en'],
                    'name_ar' => $plan['name_ar'] ?? null,
                    'billing_type' => $plan['billing_type'],
                    'monthly_minor' => $sub ? (int) round(((float) ($plan['monthly'] ?? 0)) * 100) : 0,
                    'yearly_minor' => $sub ? (int) round(((float) ($plan['yearly'] ?? 0)) * 100) : 0,
                    'once_minor' => $plan['billing_type'] === 'once' ? (int) round(((float) ($plan['once'] ?? 0)) * 100) : 0,
                    'trial_days' => $sub ? (int) ($plan['trial_days'] ?? 0) : 0,
                    'feature_keys' => array_values($plan['feature_keys'] ?? []),
                    'sort' => $sort,
                ]);

            }
        });

        PlatformAudit::record('marketplace.updated', $tool->slug);

        return response()->json(['ok' => true, 'tools' => $this->toolRows()]);
    }

    /** Workspace picker for restricted tools. */
    public function organizations(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        return response()->json(['data' => Organization::query()
            ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(mb_substr($term, 0, 80), '%_\\').'%'))
            ->orderBy('name')->limit(20)->get(['id', 'name'])->map(fn (Organization $o): array => ['id' => $o->id, 'name' => $o->name])->all()]);
    }

    public function check(MarketplaceRelease $release): JsonResponse
    {
        $this->releases->runChecks($release);

        return response()->json(['ok' => true, 'tools' => $this->toolRows()]);
    }

    public function files(MarketplaceRelease $release): JsonResponse
    {
        return response()->json(['files' => $this->editor->files($release)]);
    }

    public function file(Request $request, MarketplaceRelease $release): JsonResponse
    {
        $data = $request->validate(['path' => ['required', 'string', 'max:200']]);

        return response()->json(['content' => $this->editor->read($release, $data['path'])]);
    }

    /** Saves edited files as a brand-new draft version and runs its checks. */
    public function edit(Request $request, MarketplaceRelease $release): JsonResponse
    {
        $data = $request->validate([
            'changes' => ['required', 'array', 'min:1', 'max:200'],
            'version' => ['nullable', 'string', 'max:20', 'regex:/^\d+\.\d+\.\d+$/'],
        ]);

        foreach ($data['changes'] as $content) {
            abort_unless($content === null || is_string($content), 422);
        }

        $new = $this->editor->saveAsNewVersion($release, $data['changes'], $data['version'] ?? null);
        $this->releases->runChecks($new);

        PlatformAudit::record('marketplace.edited', $release->tool->slug.' v'.$release->version.' -> v'.$new->version);

        return response()->json(['ok' => true, 'tools' => $this->toolRows(), 'release_id' => $new->id], 201);
    }

    /** Opens a sandboxed preview of a release (demo data only) and records that the admin tried it. */
    public function preview(MarketplaceRelease $release): JsonResponse
    {
        $release->forceFill(['previewed_at' => now()])->save();

        return response()->json(['ok' => true, 'url' => url('/marketplace-preview/'.$this->previews->issueToken($release)).'/', 'tools' => $this->toolRows()]);
    }

    public function previewGateway(Request $request, MarketplaceRelease $release): JsonResponse
    {
        $data = $request->validate(['capability' => ['required', 'string', 'max:60'], 'plan' => ['required', 'string', 'max:40'], 'params' => ['nullable', 'array']]);

        return response()->json(['data' => $this->previews->call($release, $data['plan'], $data['capability'], $data['params'] ?? [])]);
    }

    public function approvePermissions(Request $request, MarketplaceRelease $release): JsonResponse
    {
        $this->releases->approvePermissions($release, $request->user());

        return response()->json(['ok' => true, 'tools' => $this->toolRows()]);
    }

    public function approveFunctional(Request $request, MarketplaceRelease $release): JsonResponse
    {
        $this->releases->approveFunctional($release, $request->user());

        return response()->json(['ok' => true, 'tools' => $this->toolRows()]);
    }

    public function publish(Request $request, MarketplaceRelease $release): JsonResponse
    {
        $data = $request->validate(['notes' => ['required', 'string', 'max:2000']]);

        $this->releases->publish($release, $data['notes']);

        return response()->json(['ok' => true, 'tools' => $this->toolRows()]);
    }

    public function rollback(MarketplaceTool $tool): JsonResponse
    {
        $this->releases->rollback($tool);

        return response()->json(['ok' => true, 'tools' => $this->toolRows()]);
    }

    public function confirmPayment(MarketplaceInstallation $installation): JsonResponse
    {
        $this->installs->confirmPayment($installation);

        return response()->json(['ok' => true, 'pending' => $this->pendingRows()]);
    }

    public function rejectPayment(MarketplaceInstallation $installation): JsonResponse
    {
        $this->installs->rejectPayment($installation);

        return response()->json(['ok' => true, 'pending' => $this->pendingRows()]);
    }

    /** @return list<array<string, mixed>> */
    private function toolRows(): array
    {
        return MarketplaceTool::query()
            ->with(['features', 'plans', 'releases', 'allowedOrganizations:organizations.id,organizations.name'])
            ->withCount(['installations as installs_count'])
            ->latest('id')
            ->get()
            ->map(fn (MarketplaceTool $tool): array => [
                'id' => $tool->id,
                'slug' => $tool->slug,
                'name_en' => $tool->name_en,
                'name_ar' => $tool->name_ar,
                'description_en' => $tool->description_en,
                'description_ar' => $tool->description_ar,
                'systems' => $tool->systems,
                'permissions' => $tool->permissions,
                'currency' => $tool->currency,
                'license_scope' => $tool->license_scope,
                'visibility' => $tool->visibility,
                'access' => $tool->access,
                'enabled_placements' => $tool->placementRules(),
                'allowed_account_plans' => array_values((array) $tool->allowed_account_plans),
                'declared_placements' => array_values((array) ($tool->liveRelease?->manifest['placements'] ?? [])),
                'organizations' => $tool->allowedOrganizations->map(fn ($o): array => ['id' => $o->id, 'name' => $o->name])->all(),
                'live_release_id' => $tool->live_release_id,
                'installs_count' => (int) $tool->installs_count,
                'features' => $tool->features->map(fn ($f): array => ['key' => $f->key, 'name_en' => $f->name_en, 'name_ar' => $f->name_ar])->all(),
                'plans' => $tool->plans->map(fn (MarketplacePlan $p): array => [
                    'key' => $p->key,
                    'name_en' => $p->name_en,
                    'name_ar' => $p->name_ar,
                    'billing_type' => $p->billing_type,
                    'monthly' => $p->monthly_minor / 100,
                    'yearly' => $p->yearly_minor / 100,
                    'once' => $p->once_minor / 100,
                    'trial_days' => $p->trial_days,
                    'feature_keys' => $p->feature_keys,
                ])->all(),
                'releases' => $tool->releases->map(fn (MarketplaceRelease $r): array => [
                    'id' => $r->id,
                    'version' => $r->version,
                    'status' => $r->status,
                    'checks' => $r->checks ?? [],
                    'permissions' => $r->manifest['permissions'] ?? [],
                    'notes' => $r->notes,
                    'package_name' => $r->package_name,
                    'previewed' => $r->previewed_at !== null,
                    'changelog' => ['en' => (string) ($r->manifest['changelog']['en'] ?? ''), 'ar' => (string) ($r->manifest['changelog']['ar'] ?? '')],
                    'package_size' => (int) $r->package_size,
                    'published_at' => $r->published_at?->toIso8601String(),
                    'created_at' => $r->created_at?->toIso8601String(),
                ])->all(),
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function pendingRows(): array
    {
        return MarketplaceInstallation::query()
            ->with(['organization:id,name', 'tool:id,slug,name_en,name_ar,currency'])
            ->whereNotNull('requested_plan_key')
            ->oldest('id')
            ->get()
            ->map(fn (MarketplaceInstallation $i): array => [
                'id' => $i->id,
                'organization' => $i->organization?->name,
                'tool' => $i->tool?->name_en,
                'plan_key' => $i->requested_plan_key,
                'cycle' => $i->requested_cycle,
                'amount_minor' => $i->amount_minor,
                'currency' => $i->currency,
                'method' => $i->payment_method,
                'reference' => $i->payment_reference,
                'notes' => $i->payment_notes,
            ])
            ->all();
    }
}
