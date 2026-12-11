<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceInstallation;
use App\Models\MarketplaceTool;

/**
 * The server-side answer to "may this workspace use this feature of this tool?". Tool code and the browser are never
 * trusted for this: the gateway that serves tool requests asks the gate on every call.
 */
final class MarketplaceFeatureGate
{
    public function allows(int $organizationId, string $toolSlug, string $featureKey): bool
    {
        return in_array($featureKey, $this->featureKeys($organizationId, $toolSlug), true);
    }

    /** @return list<string> */
    public function featureKeys(int $organizationId, string $toolSlug): array
    {
        $tool = MarketplaceTool::query()->where('slug', $toolSlug)->first();

        if ($tool === null) {
            return [];
        }

        $installation = MarketplaceInstallation::query()
            ->where('organization_id', $organizationId)
            ->where('marketplace_tool_id', $tool->id)
            ->first();

        if ($installation === null || ! $installation->enabled || ! $installation->isUsable()) {
            return [];
        }

        $plan = $tool->plans()->where('key', $installation->plan_key)->first();

        return $plan === null ? [] : array_values(array_map('strval', (array) $plan->feature_keys));
    }
}
