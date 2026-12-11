<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceInstallation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'auto_renew' => 'boolean',
            'amount_minor' => 'integer',
            'trial_ends_at' => 'datetime',
            'renews_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<MarketplaceTool, $this> */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(MarketplaceTool::class, 'marketplace_tool_id');
    }

    /** A paid plan only works once it is confirmed; a trial that ended unpaid or a cancelled subscription past its period stops working. */
    public function isUsable(): bool
    {
        if ($this->status !== 'active' || $this->plan_key === null) {
            return false;
        }

        if ($this->tool !== null && ! $this->tool->isAvailableTo($this->organization_id)) {
            return false;
        }

        if ($this->trial_ends_at !== null && $this->trial_ends_at->isPast()) {
            return false;
        }

        if ($this->renews_at !== null && ! $this->auto_renew && $this->renews_at->isPast()) {
            return false;
        }

        return true;
    }
}
