<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketplaceTool extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'systems' => 'array',
            'permissions' => 'array',
            'enabled_placements' => 'array',
            'allowed_account_plans' => 'array',
            'hue' => 'integer',
        ];
    }

    /**
     * Where an admin put this tool in the site: a place plus a position (top, bottom or a toolbar button).
     * Older records stored only the place name, which means the bottom of that page.
     *
     * @return list<array{slot: string, position: string}>
     */
    public function placementRules(): array
    {
        $known = (array) config('marketplace.placements');

        return collect((array) $this->enabled_placements)
            ->map(fn (mixed $rule): array => is_array($rule)
                ? ['slot' => (string) ($rule['slot'] ?? ''), 'position' => (string) ($rule['position'] ?? 'bottom')]
                : ['slot' => (string) $rule, 'position' => 'bottom'])
            ->filter(fn (array $rule): bool => isset($known[$rule['slot']]) && in_array($rule['position'], (array) config('marketplace.positions'), true))
            ->values()
            ->all();
    }

    /** @return HasMany<MarketplaceFeature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(MarketplaceFeature::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<MarketplacePlan, $this> */
    public function plans(): HasMany
    {
        return $this->hasMany(MarketplacePlan::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<MarketplaceRelease, $this> */
    public function releases(): HasMany
    {
        return $this->hasMany(MarketplaceRelease::class)->latest('id');
    }

    /** @return BelongsTo<MarketplaceRelease, $this> */
    public function liveRelease(): BelongsTo
    {
        return $this->belongsTo(MarketplaceRelease::class, 'live_release_id');
    }

    /** @return BelongsToMany<Organization, $this> */
    public function allowedOrganizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'marketplace_tool_access', 'marketplace_tool_id', 'organization_id')->withTimestamps();
    }

    /** A tool open to everyone, limited to picked workspaces, or limited to workspaces on certain AccoNova plans. */
    public function isAvailableTo(int $organizationId): bool
    {
        return match ($this->access) {
            'selected' => $this->allowedOrganizations()->whereKey($organizationId)->exists(),
            'plans' => in_array(BillingAccount::query()->where('organization_id', $organizationId)->value('plan_key'), (array) $this->allowed_account_plans, true),
            default => true,
        };
    }

    /** @return HasMany<MarketplaceInstallation, $this> */
    public function installations(): HasMany
    {
        return $this->hasMany(MarketplaceInstallation::class);
    }

    /**
     * Tools customers can see: a live release and public visibility.
     *
     * @param  Builder<MarketplaceTool>  $query
     * @return Builder<MarketplaceTool>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNotNull('live_release_id')->where('visibility', 'public');
    }
}
