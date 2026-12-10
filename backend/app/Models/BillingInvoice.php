<?php

namespace App\Models;

use App\Services\Platform\StaffCommissionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingInvoice extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(function (self $invoice): void {
            if (
                $invoice->status === 'paid'
                && $invoice->amount_paid_minor > 0
                && ($invoice->wasRecentlyCreated || $invoice->wasChanged('status'))
            ) {
                app(StaffCommissionService::class)->recordPaymentSafely(
                    (int) $invoice->organization_id,
                    'invoice:'.$invoice->provider_invoice_id,
                    (int) $invoice->amount_paid_minor,
                    (string) ($invoice->currency ?: 'USD'),
                    $invoice->paid_at,
                );
            }
        });
    }

    protected function casts(): array
    {
        return [
            'amount_due_minor' => 'integer',
            'amount_paid_minor' => 'integer',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
