<?php

namespace App\Services\Platform;

use App\Models\BillingAccount;
use App\Models\PlatformRelease;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Delivers product announcements: one notification per member of the audience,
 * an optional banner, and the "new" badge on a feature for a limited time.
 */
final class PlatformReleaseService
{
    /** Announce a release for the first time, or when it moves to the released stage. */
    public function deliver(PlatformRelease $release): void
    {
        if ($release->status === 'released') {
            $release->released_at ??= now();
            $release->new_until ??= $release->released_at->copy()->addDays($release->new_days);
            $release->banner_until = $release->showsBanner()
                ? $release->released_at->copy()->addDays($release->banner_days)
                : null;
        } else {
            $release->banner_until = $release->showsBanner()
                ? ($release->release_at ?? now()->addDays($release->banner_days))
                : null;
        }

        if ($release->sendsNotification() && $release->notified_stage !== $release->status) {
            $release->notified_count = $this->notify($release);
            $release->notified_stage = $release->status;
        }

        $release->save();
    }

    public function publish(PlatformRelease $release): void
    {
        $release->status = 'released';
        $release->released_at = now();
        $release->new_until = null;
        $this->deliver($release);
    }

    private function notify(PlatformRelease $release): int
    {
        $stage = $release->status;
        $sent = 0;
        $data = json_encode([
            'phase' => $stage,
            'title_ar' => $release->title_ar,
            'title_en' => $release->title_en,
            'body_ar' => $release->body_ar,
            'body_en' => $release->body_en,
        ], JSON_UNESCAPED_UNICODE);

        $query = DB::table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->whereNull('users.banned_at')
            ->select('memberships.id', 'memberships.organization_id', 'memberships.user_id')
            ->orderBy('memberships.id');

        if ($release->audience_type === 'plans') {
            $query->join('billing_accounts', 'billing_accounts.organization_id', '=', 'memberships.organization_id')
                ->whereIn('billing_accounts.plan_key', (array) $release->plan_keys)
                ->whereIn('billing_accounts.status', ['active', 'trialing']);
        }

        $query->chunk(500, function ($rows) use ($release, $stage, $data, &$sent): void {
            $now = now();

            $sent += DB::table('workspace_notifications')->insertOrIgnore($rows->map(fn ($row): array => [
                'organization_id' => $row->organization_id,
                'user_id' => $row->user_id,
                'event_key' => "release:{$release->id}:{$stage}",
                'kind' => 'product_update',
                'category' => 'product',
                'data' => $data,
                'url' => $release->link_url,
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        });

        return $sent;
    }

    /**
     * Banners the signed-in workspace should see right now.
     *
     * @return list<array{id: int, phase: string, title_ar: string, title_en: string, link: ?string}>
     */
    public function bannersFor(?int $organizationId): array
    {
        return $this->audience($organizationId, PlatformRelease::query()
            ->whereIn('delivery', ['banner', 'both'])
            ->where('banner_until', '>', now()))
            ->map(fn (PlatformRelease $release): array => [
                'id' => $release->id,
                'phase' => $release->status,
                'title_ar' => $release->title_ar,
                'title_en' => $release->title_en,
                'link' => $release->link_url,
            ])->values()->all();
    }

    /**
     * Navigation paths that carry the "new" badge for this workspace.
     *
     * @return list<string>
     */
    public function newPathsFor(?int $organizationId): array
    {
        return $this->audience($organizationId, PlatformRelease::query()
            ->where('status', 'released')
            ->whereNotNull('feature_path')
            ->where('new_until', '>', now()))
            ->pluck('feature_path')->unique()->values()->all();
    }

    /**
     * @param  Builder<PlatformRelease>  $query
     * @return Collection<int, PlatformRelease>
     */
    private function audience(?int $organizationId, $query)
    {
        $account = $organizationId
            ? BillingAccount::query()->where('organization_id', $organizationId)->first(['plan_key', 'status'])
            : null;

        return $query->get()->filter(fn (PlatformRelease $release): bool => $release->reaches($account?->plan_key, $account?->status));
    }
}
