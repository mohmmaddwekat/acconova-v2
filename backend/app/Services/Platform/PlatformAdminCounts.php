<?php

namespace App\Services\Platform;

use App\Models\BillingManualPayment;
use App\Models\MarketingContactMessage;
use Illuminate\Support\Facades\Schema;

/**
 * Counters shown in the platform-admin sidebar and notification bell.
 */
final class PlatformAdminCounts
{
    /**
     * Items that currently need a platform admin's attention.
     *
     * @return array{manual_payments: int, contacts: int, notifications: int}
     */
    public function snapshot(): array
    {
        return [
            'notifications' => auth()->user() ? app(PlatformAdminFeed::class)->unreadCount(auth()->user()) : 0,
            'manual_payments' => $this->can('manual-payments') && Schema::hasTable('billing_manual_payments')
                ? BillingManualPayment::query()->where('status', 'pending')->count()
                : 0,
            'contacts' => $this->can('contacts') && Schema::hasTable('marketing_contact_messages')
                ? MarketingContactMessage::query()->where('status', 'new')->count()
                : 0,
        ];
    }

    private function can(string $section): bool
    {
        $user = auth()->user();

        return $user === null || PlatformAccess::allows($user, $section);
    }
}
