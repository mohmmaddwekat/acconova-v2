<?php

namespace App\Queries\Platform;

use App\Models\MarketplaceInstallation;
use App\Models\MarketplacePlan;
use App\Models\MarketplaceRelease;
use App\Models\MarketplaceTool;
use App\Models\Organization;

/**
 * What the marketplace admin screens show: tools with their features, plans and releases, pending payments and form options.
 */
class MarketplaceAdminQuery
{
    /**
     * @return array<string, mixed>
     */
    public function options(): array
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

    /**
     * Workspace picker for restricted tools.
     *
     * @return list<array{id: int, name: string}>
     */
    public function organizations(string $term): array
    {
        $term = trim($term);

        return Organization::query()
            ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(mb_substr($term, 0, 80), '%_\\').'%'))
            ->orderBy('name')->limit(20)->get(['id', 'name'])->map(fn (Organization $o): array => ['id' => $o->id, 'name' => $o->name])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toolRows(): array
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

    /**
     * @return list<array<string, mixed>>
     */
    public function pendingRows(): array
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
