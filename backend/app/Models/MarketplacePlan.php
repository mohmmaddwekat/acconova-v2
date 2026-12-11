<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplacePlan extends Model
{
    public const BILLING_TYPES = ['free', 'once', 'subscription'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'feature_keys' => 'array',
            'monthly_minor' => 'integer',
            'yearly_minor' => 'integer',
            'once_minor' => 'integer',
            'trial_days' => 'integer',
        ];
    }

    /** @return BelongsTo<MarketplaceTool, $this> */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(MarketplaceTool::class, 'marketplace_tool_id');
    }

    /** Amount in minor units for the chosen cycle; null when the cycle does not apply to this plan. */
    public function amountFor(?string $cycle): ?int
    {
        return match ($this->billing_type) {
            'free' => 0,
            'once' => $this->once_minor,
            'subscription' => match ($cycle) {
                'monthly' => $this->monthly_minor ?: null,
                'yearly' => $this->yearly_minor ?: null,
                default => null,
            },
            default => null,
        };
    }
}
