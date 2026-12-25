<?php

namespace App\Actions\Platform;

use App\Models\MarketplaceInstallation;
use App\Models\MarketplaceTool;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateMarketplaceTool
{
    /**
     * Save a tool's settings and plans after checking the plan rules: known features, prices that fit the billing type,
     * no removal of plans in use, at least one account plan when access is by plan, and a live release before going public.
     *
     * @param  array<string, mixed>  $data  validated input
     *
     * @throws ValidationException
     */
    public function execute(MarketplaceTool $tool, array $data): void
    {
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
    }
}
