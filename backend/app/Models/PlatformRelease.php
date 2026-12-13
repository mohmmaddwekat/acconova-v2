<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformRelease extends Model
{
    public const STATUSES = ['coming_soon', 'released'];

    public const DELIVERIES = ['notification', 'banner', 'both'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'plan_keys' => 'array',
            'release_at' => 'datetime',
            'released_at' => 'datetime',
            'new_until' => 'datetime',
            'banner_until' => 'datetime',
        ];
    }

    public function sendsNotification(): bool
    {
        return in_array($this->delivery, ['notification', 'both'], true);
    }

    public function showsBanner(): bool
    {
        return in_array($this->delivery, ['banner', 'both'], true);
    }

    public function reaches(?string $planKey, ?string $accountStatus): bool
    {
        if ($this->audience_type === 'all') {
            return true;
        }

        return in_array($planKey, (array) $this->plan_keys, true)
            && in_array($accountStatus, ['active', 'trialing'], true);
    }
}
