<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformPromotion extends Model
{
    public const TYPES = ['percent', 'fixed'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'plan_keys' => 'array',
            'active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return HasMany<PlatformPromotionRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(PlatformPromotionRedemption::class);
    }

    /**
     * Redemptions that still count: a cancelled or rejected request frees the code.
     *
     * @return HasMany<PlatformPromotionRedemption, $this>
     */
    public function liveRedemptions(): HasMany
    {
        return $this->redemptions()->whereHas(
            'payment',
            fn ($query) => $query->whereIn('status', ['pending', 'confirmed']),
        );
    }
}
