<?php

namespace App\Services\Platform;

use App\Models\BillingAccount;
use App\Models\BillingManualPayment;
use App\Models\MarketingContactMessage;
use App\Models\Organization;
use App\Models\PlatformSetting;
use App\Models\PlatformStaffCommission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Activity feed for platform admins, assembled from the records the platform
 * already keeps, so it needs no event table of its own.
 */
final class PlatformAdminFeed
{
    private const PER_SOURCE = 25;

    /** Which admin section an event belongs to. */
    private const TYPE_SECTIONS = [
        'organization_created' => 'organizations',
        'user_registered' => 'users',
        'manual_payment_requested' => 'manual-payments',
        'manual_payment_confirmed' => 'manual-payments',
        'contact_message' => 'contacts',
        'payment_problem' => 'subscriptions',
        'commission_earned' => 'team',
    ];

    /**
     * Newest events first.
     *
     * @return list<array{id: string, type: string, at: string, href: string, name: string|null, detail: string|null, amount_minor: int|null, currency: string|null}>
     */
    public function events(int $limit = 60, ?User $viewer = null): array
    {
        return $this->collect($viewer)
            ->sortByDesc('at')
            ->take($limit)
            ->values()
            ->all();
    }

    public function unreadCount(User $user): int
    {
        $seen = $this->seenAt($user);

        return $this->collect($user)
            ->filter(fn (array $event): bool => $seen === null || $event['at'] > $seen->toIso8601String())
            ->count();
    }

    public function markAllRead(User $user): void
    {
        PlatformSetting::write(['admin_feed_seen.'.$user->id => now()->toIso8601String()]);
    }

    public function seenAt(User $user): ?CarbonImmutable
    {
        $value = PlatformSetting::read('admin_feed_seen.'.$user->id);

        return $value ? CarbonImmutable::parse($value) : null;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function collect(?User $viewer = null): Collection
    {
        $events = collect();

        Organization::query()->latest('created_at')->limit(self::PER_SOURCE)->get(['id', 'name', 'created_at'])
            ->each(fn (Organization $organization) => $events->push($this->event(
                'org:'.$organization->id, 'organization_created', $organization->created_at, '/admin/organizations', $organization->name,
            )));

        User::query()->latest('created_at')->limit(self::PER_SOURCE)->get(['id', 'name', 'email', 'created_at'])
            ->each(fn (User $user) => $events->push($this->event(
                'user:'.$user->id, 'user_registered', $user->created_at, '/admin/users', $user->name, $user->email,
            )));

        if (Schema::hasTable('billing_manual_payments')) {
            BillingManualPayment::query()->with('organization:id,name')->latest('id')->limit(self::PER_SOURCE)->get()
                ->each(function (BillingManualPayment $payment) use ($events): void {
                    $isPending = $payment->status === 'pending';
                    $at = $isPending ? ($payment->requested_at ?? $payment->created_at) : ($payment->confirmed_at ?? $payment->created_at);

                    if (! in_array($payment->status, ['pending', 'confirmed'], true) || ! $at) {
                        return;
                    }

                    $events->push($this->event(
                        'payment:'.$payment->id.':'.$payment->status,
                        $isPending ? 'manual_payment_requested' : 'manual_payment_confirmed',
                        $at,
                        '/admin/manual-payments',
                        (string) $payment->organization?->name,
                        null,
                        (int) $payment->amount_minor,
                        (string) $payment->currency,
                    ));
                });
        }

        if (Schema::hasTable('marketing_contact_messages')) {
            MarketingContactMessage::query()->latest('id')->limit(self::PER_SOURCE)->get()
                ->each(fn (MarketingContactMessage $message) => $events->push($this->event(
                    'contact:'.$message->id, 'contact_message', $message->created_at, '/admin/contacts', $message->name, $message->subject,
                )));
        }

        if (Schema::hasTable('billing_accounts')) {
            BillingAccount::query()->with('organization:id,name')->whereIn('status', ['past_due', 'unpaid'])
                ->latest('updated_at')->limit(self::PER_SOURCE)->get()
                ->each(fn (BillingAccount $account) => $events->push($this->event(
                    'billing:'.$account->id.':'.$account->status, 'payment_problem', $account->updated_at, '/admin/subscriptions', (string) $account->organization?->name, $account->status,
                )));
        }

        if (Schema::hasTable('platform_staff_commissions')) {
            PlatformStaffCommission::query()->with(['staff:id,name', 'organization:id,name'])->latest('id')->limit(self::PER_SOURCE)->get()
                ->each(fn (PlatformStaffCommission $commission) => $events->push($this->event(
                    'commission:'.$commission->id, 'commission_earned', $commission->earned_at, '/admin/team',
                    (string) $commission->staff?->name, (string) $commission->organization?->name,
                    $commission->commission_minor, $commission->currency,
                )));
        }

        $allowed = $viewer ? PlatformAccess::keysFor($viewer) : null;

        return $events->filter(fn (array $event): bool => $event['at'] !== ''
            && ($allowed === null || in_array(self::TYPE_SECTIONS[$event['type']] ?? 'overview', $allowed, true)));
    }

    /**
     * @return array{id: string, type: string, at: string, href: string, name: string|null, detail: string|null, amount_minor: int|null, currency: string|null}
     */
    private function event(
        string $id,
        string $type,
        mixed $at,
        string $href,
        ?string $name = null,
        ?string $detail = null,
        ?int $amountMinor = null,
        ?string $currency = null,
    ): array {
        return [
            'id' => $id,
            'type' => $type,
            'at' => $at ? CarbonImmutable::parse($at)->toIso8601String() : '',
            'href' => $href,
            'name' => $name,
            'detail' => $detail,
            'amount_minor' => $amountMinor,
            'currency' => $currency,
        ];
    }
}
