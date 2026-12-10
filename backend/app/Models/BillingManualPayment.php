<?php

namespace App\Models;

use App\Services\Platform\StaffCommissionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingManualPayment extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(function (self $payment): void {
            if (
                $payment->status === 'confirmed'
                && ($payment->wasRecentlyCreated || $payment->wasChanged('status'))
            ) {
                app(StaffCommissionService::class)->recordPaymentSafely(
                    (int) $payment->organization_id,
                    'manual:'.$payment->id,
                    (int) $payment->amount_minor,
                    (string) ($payment->currency ?: 'USD'),
                    $payment->paid_at,
                );
            }
        });
    }

    protected function casts(): array
    {
        return [
            'period_count' => 'integer',
            'amount_minor' => 'integer',
            'service_period_start' => 'datetime',
            'service_period_end' => 'datetime',
            'paid_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'requested_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
