<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformStaffAdjustment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }

    /** @return BelongsTo<PlatformStaff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(PlatformStaff::class, 'platform_staff_id');
    }
}
