<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\BillingAccount;
use App\Models\MarketplaceInstallation;
use App\Models\MarketplacePlan;
use App\Models\MarketplaceRelease;
use App\Models\MarketplaceTool;
use App\Services\Marketplace\MarketplaceFeatureGate;
use App\Services\Marketplace\MarketplaceInstallService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class MarketplaceController extends Controller
{
    public function __construct(
        private readonly MarketplaceInstallService $installs,
        private readonly MarketplaceFeatureGate $gate,
    ) {}

    public function page(): Response
    {
        return Inertia::render('Marketplace/Index');
    }

    public function catalog(Request $request): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'workspace.settings.view');

        return response()->json(['data' => $this->payload()]);
    }

    public function subscribe(Request $request, MarketplaceTool $tool): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'workspace.settings.manage');

        $data = $request->validate([
            'plan' => ['required', 'string', 'max:40'],
            'cycle' => ['nullable', Rule::in(['monthly', 'yearly'])],
            'method' => ['nullable', Rule::in(['manual', 'card'])],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $method = $data['method'] ?? 'manual';

        if ($method === 'card' && ! $this->installs->cardAvailable()) {
            throw ValidationException::withMessages(['method' => ['Card payment is not available right now.']]);
        }

        $installation = $this->installs->subscribe(
            app(TenantContext::class)->organization(),
            $request->user(),
            $tool,
            $data['plan'],
            $data['cycle'] ?? null,
            $method,
            $data['reference'] ?? null,
            $data['notes'] ?? null,
        );

        $checkoutUrl = null;

        if ($installation->requested_plan_key !== null && $method === 'card') {
            try {
                $checkoutUrl = $this->installs->cardCheckoutUrl($installation, $request->user());
            } catch (\RuntimeException) {
                throw ValidationException::withMessages(['method' => ['Could not start the card payment. Try again or choose manual payment.']]);
            }
        }

        return response()->json(['ok' => true, 'status' => $installation->status, 'checkout_url' => $checkoutUrl, 'data' => $this->payload()], 201);
    }

    public function toggle(Request $request, MarketplaceInstallation $installation): JsonResponse
    {
        $this->authorizeInstallation($request, $installation);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        $this->installs->setEnabled($installation, (bool) $data['enabled']);

        return response()->json(['ok' => true, 'data' => $this->payload()]);
    }

    public function autoRenew(Request $request, MarketplaceInstallation $installation): JsonResponse
    {
        $this->authorizeInstallation($request, $installation);
        $data = $request->validate(['auto_renew' => ['required', 'boolean']]);

        $this->installs->setAutoRenew($installation, (bool) $data['auto_renew']);

        return response()->json(['ok' => true, 'data' => $this->payload()]);
    }

    public function update(Request $request, MarketplaceInstallation $installation): JsonResponse
    {
        $this->authorizeInstallation($request, $installation);

        $this->installs->applyUpdate($installation);

        return response()->json(['ok' => true, 'data' => $this->payload()]);
    }

    public function destroy(Request $request, MarketplaceInstallation $installation): JsonResponse
    {
        $this->authorizeInstallation($request, $installation);

        $this->installs->uninstall($installation);

        return response()->json(['ok' => true, 'data' => $this->payload()]);
    }

    /** Which features of a tool this workspace can use right now; the tool shell asks this on every load. */
    public function features(Request $request, MarketplaceTool $tool): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'workspace.settings.view');

        return response()->json([
            'features' => $this->gate->featureKeys(app(TenantContext::class)->organization()->id, $tool->slug),
        ]);
    }

    /** Installed tools that should show on the page the user is on: this page's place plus the site-wide one. */
    public function placements(Request $request): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'workspace.settings.view');

        $slots = $this->slotsForPath((string) $request->query('path', '/app'));
        $formSlots = array_filter((array) $request->query('slots', []), fn (mixed $slot): bool => is_string($slot) && str_starts_with($slot, 'form.') && isset(config('marketplace.placements')[$slot]));
        $slots = [...$slots, ...$formSlots];
        $config = (array) config('marketplace.placements');

        $installations = MarketplaceInstallation::query()
            ->where('organization_id', app(TenantContext::class)->organization()->id)
            ->where('enabled', true)
            ->with(['tool', 'tool.liveRelease'])
            ->get()
            ->filter(fn (MarketplaceInstallation $installation): bool => $installation->isUsable());

        $rows = [];

        foreach ($installations as $installation) {
            foreach ($installation->tool->placementRules() as $rule) {
                if (in_array($rule['slot'], $slots, true)) {
                    $rows[] = ['slot' => $rule['slot'], 'position' => $rule['position'], 'installation_id' => $installation->id, 'name_en' => $installation->tool->name_en, 'name_ar' => $installation->tool->name_ar, 'height' => (int) $config[$rule['slot']][2]];
                }
            }
        }

        return response()->json(['data' => $rows]);
    }

    /**
     * The places that apply to a page: the most specific page place, then the site-wide one.
     *
     * @return list<string>
     */
    private function slotsForPath(string $path): array
    {
        $path = '/'.trim($path, '/');
        $best = null;
        $bestLength = -1;

        foreach ((array) config('marketplace.placements') as $slot => $info) {
            $page = $info[3] ?? null;

            if ($page === null || str_starts_with((string) $slot, 'form.')) {
                continue;
            }

            $matches = $page === '/app' ? $path === '/app' : ($path === $page || str_starts_with($path, $page.'/'));

            if ($matches && strlen($page) > $bestLength) {
                $best = $slot;
                $bestLength = strlen($page);
            }
        }

        return array_values(array_filter([$best, 'site.global']));
    }

    /**
     * Where inside the site this tool shows up: the places an admin put it in.
     *
     * @return list<array{slot: string, position: string, name_en: string, name_ar: string, where_en: string, where_ar: string, path: string}>
     */
    private function activePlacements(MarketplaceTool $tool): array
    {
        $known = (array) config('marketplace.placements');

        return collect($tool->placementRules())
            ->map(fn (array $rule): array => ['slot' => $rule['slot'], 'position' => $rule['position'], 'name_en' => $known[$rule['slot']][0], 'name_ar' => $known[$rule['slot']][1], 'path' => $known[$rule['slot']][3] ?? '/app', 'where_en' => $known[$rule['slot']][4], 'where_ar' => $known[$rule['slot']][5]])
            ->values()
            ->all();
    }

    private function authorizeInstallation(Request $request, MarketplaceInstallation $installation): void
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'workspace.settings.manage');

        abort_unless($installation->organization_id === app(TenantContext::class)->organization()->id, 404);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        $organizationId = app(TenantContext::class)->organization()->id;

        $installed = MarketplaceInstallation::query()
            ->where('organization_id', $organizationId)
            ->get()
            ->keyBy('marketplace_tool_id');

        $tools = MarketplaceTool::query()
            ->visible()
            ->orWhereIn('id', $installed->keys())
            ->with(['features', 'plans', 'liveRelease', 'releases'])
            ->orderBy('name_en')
            ->get();

        $currentPlanKey = BillingAccount::query()->where('organization_id', $organizationId)->value('plan_key');
        $currentPlan = $currentPlanKey ? (string) config('billing.plans.'.$currentPlanKey.'.name_en', $currentPlanKey) : null;

        return [
            'card_available' => $this->installs->cardAvailable(),
            'tools' => $tools->map(function (MarketplaceTool $tool) use ($installed, $organizationId, $currentPlan): array {
                /** @var MarketplaceInstallation|null $install */
                $install = $installed->get($tool->id);
                $live = $tool->liveRelease?->version;

                return [
                    'id' => $tool->id,
                    'slug' => $tool->slug,
                    'name_en' => $tool->name_en,
                    'name_ar' => $tool->name_ar,
                    'description_en' => $tool->description_en,
                    'description_ar' => $tool->description_ar,
                    'systems' => $tool->systems,
                    'currency' => $tool->currency,
                    'version' => $live,
                    'available' => $live !== null && $tool->visibility === 'public',
                    'locked' => ! $tool->isAvailableTo($organizationId),
                    'lock_reason' => $tool->access === 'plans' ? 'plans' : ($tool->access === 'selected' ? 'selected' : null),
                    'current_plan' => $currentPlan,
                    'placements' => $this->activePlacements($tool),
                    'permissions' => array_values((array) ($tool->liveRelease?->manifest['permissions'] ?? $tool->permissions)),
                    'help' => $tool->liveRelease?->manifest['help'] ?? null,
                    'changelog' => $tool->releases
                        ->whereIn('status', ['live', 'previous'])
                        ->sortByDesc('published_at')
                        ->map(fn (MarketplaceRelease $r): array => ['version' => $r->version, 'notes' => $r->notes, 'published_at' => $r->published_at?->toDateString(), 'current' => $r->id === $tool->live_release_id])
                        ->values()
                        ->all(),
                    'required_plans' => $tool->access === 'plans' ? collect((array) $tool->allowed_account_plans)->map(fn (string $key): string => (string) config('billing.plans.'.$key.'.name_en', $key))->values()->all() : [],
                    'features' => $tool->features->map(fn ($f): array => ['key' => $f->key, 'name_en' => $f->name_en, 'name_ar' => $f->name_ar])->all(),
                    'plans' => $tool->plans->map(fn (MarketplacePlan $p): array => [
                        'key' => $p->key,
                        'name_en' => $p->name_en,
                        'name_ar' => $p->name_ar,
                        'billing_type' => $p->billing_type,
                        'monthly_minor' => $p->monthly_minor,
                        'yearly_minor' => $p->yearly_minor,
                        'once_minor' => $p->once_minor,
                        'trial_days' => $p->trial_days,
                        'feature_keys' => $p->feature_keys,
                    ])->all(),
                    'installation' => $install === null ? null : [
                        'id' => $install->id,
                        'plan_key' => $install->plan_key,
                        'status' => $install->status,
                        'requested_plan_key' => $install->requested_plan_key,
                        'billing_cycle' => $install->billing_cycle,
                        'enabled' => $install->enabled,
                        'auto_renew' => $install->auto_renew,
                        'payment_method' => $install->payment_method,
                        'cancelled_at' => $install->cancelled_at?->toIso8601String(),
                        'version' => $install->version,
                        'usable' => $install->isUsable(),
                        'locked' => ! $tool->isAvailableTo($organizationId),
                        'update_available' => $this->installs->updateAvailable($install, $live),
                        'trial_ends_at' => $install->trial_ends_at?->toIso8601String(),
                        'renews_at' => $install->renews_at?->toIso8601String(),
                    ],
                ];
            })->values()->all(),
        ];
    }
}
