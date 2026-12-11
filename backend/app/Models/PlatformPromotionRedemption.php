<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformPromotionRedemption extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<PlatformPromotion, $this> */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(PlatformPromotion::class, 'platform_promotion_id');
    }

    /** @return BelongsTo<BillingManualPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(BillingManualPayment::class, 'billing_manual_payment_id');
    }
}
