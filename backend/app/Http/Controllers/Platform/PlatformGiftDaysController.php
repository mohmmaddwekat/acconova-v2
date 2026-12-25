<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\GiftSubscriptionDays;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\RunPlatformGiftDaysRequest;
use App\Models\Organization;
use App\Services\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;

/**
 * Gives a workspace extra free days by moving its trial or manual-period end.
 */
final class PlatformGiftDaysController extends Controller
{
    public function __invoke(RunPlatformGiftDaysRequest $request, Organization $organization, GiftSubscriptionDays $gift): JsonResponse
    {
        $data = $request->validated();
        $days = (int) $data['days'];

        $account = $gift->execute($organization, $days);
        $endsAt = $account->billing_source === 'trial' ? $account->trial_ends_at : $account->current_period_end;

        PlatformAudit::record('subscription.days_gifted', $organization->name, [
            'organization_id' => $organization->id,
            'days' => $days,
            'reason' => $data['reason'],
            'ends_at' => $endsAt?->toIso8601String(),
        ]);

        return response()->json(['ok' => true, 'status' => $account->status, 'ends_at' => $endsAt?->toIso8601String()]);
    }
}
