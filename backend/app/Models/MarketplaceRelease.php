<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceRelease extends Model
{
    public const CHECK_KEYS = ['pkg', 'dep', 'iso', 'av', 'inst', 'func', 'perm'];

    /** Checks the platform runs by itself; the other two are signed off by an admin. */
    public const AUTOMATED_CHECKS = ['pkg', 'dep', 'iso', 'inst'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'manifest' => 'array',
            'checks' => 'array',
            'permissions_approved_at' => 'datetime',
            'functional_approved_at' => 'datetime',
            'previewed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MarketplaceTool, $this> */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(MarketplaceTool::class, 'marketplace_tool_id');
    }
}
