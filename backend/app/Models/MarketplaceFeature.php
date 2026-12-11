<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceFeature extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<MarketplaceTool, $this> */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(MarketplaceTool::class, 'marketplace_tool_id');
    }
}
