<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformStaffPayroll extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'base_minor' => 'integer',
            'commissions_minor' => 'integer',
            'adjustments_minor' => 'integer',
            'total_minor' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<PlatformStaff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(PlatformStaff::class, 'platform_staff_id');
    }
}
