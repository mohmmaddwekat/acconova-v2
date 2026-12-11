<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\BillingAccount;
use App\Models\Organization;
use App\Services\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives a workspace extra free days by moving its trial or manual-period end.
 * Card subscriptions are owned by Stripe, so they are never changed here.
 */
final class PlatformGiftDaysController extends Controller
{
    public function __invoke(Request $request, Organization $organization): JsonResponse
    {
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ]);

        $days = (int) $data['days'];

        $account = DB::transaction(function () use ($organization, $days): BillingAccount {
            $account = BillingAccount::query()
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                return BillingAccount::query()->create([
                    'organization_id' => $organization->id,
                    'billing_source' => 'trial',
                    'status' => 'trialing',
                    'trial_ends_at' => now()->addDays($days),
                ]);
            }

            if (filled($account->provider_subscription_id) || $account->billing_source === 'stripe') {
                throw ValidationException::withMessages([
                    'days' => 'This workspace pays by card through Stripe. Extend it from Stripe instead.',
                ]);
            }

            if ($account->billing_source === 'trial') {
                $account->forceFill([
                    'status' => 'trialing',
                    'trial_ends_at' => max(now(), $account->trial_ends_at ?? now())->addDays($days),
                ])->save();

                return $account;
            }

            if ($account->billing_source === 'manual') {
                $account->forceFill([
                    'status' => in_array($account->status, ['active', 'trialing'], true) ? $account->status : 'active',
                    'current_period_end' => max(now(), $account->current_period_end ?? now())->addDays($days),
                ])->save();

                return $account;
            }

            throw ValidationException::withMessages([
                'days' => 'This workspace subscription cannot be extended from here.',
            ]);
        });

        $endsAt = $account->billing_source === 'trial' ? $account->trial_ends_at : $account->current_period_end;

        PlatformAudit::record('subscription.days_gifted', $organization->name, [
            'organization_id' => $organization->id,
            'days' => $days,
            'reason' => $data['reason'],
            'ends_at' => $endsAt?->toIso8601String(),
        ]);

        return response()->json([
            'ok' => true,
            'status' => $account->status,
            'ends_at' => $endsAt?->toIso8601String(),
        ]);
    }
}
