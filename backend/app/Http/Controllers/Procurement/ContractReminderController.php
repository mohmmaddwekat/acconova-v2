<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Services\Notifications\ContractReminders;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ContractReminderController extends Controller
{
    public function settings(Request $request, ContractReminders $reminders): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.contracts.view');
        $preference = $reminders->preference(app(TenantContext::class)->id(), $request->user()->id);

        return response()->json([
            'enabled' => (bool) ($preference?->enabled ?? false),
            'obligation_days' => (int) ($preference?->obligation_days ?? 7),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function configure(Request $request, ContractReminders $reminders): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.contracts.view');
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'obligation_days' => ['required', 'integer', 'between:0,30']]);
        $organization = app(TenantContext::class)->id();
        $user = $request->user()->id;
        $membershipId = DB::transaction(function () use ($organization, $user, $data, $reminders): int {
            $membership = DB::table('memberships')->where('organization_id', $organization)->where('user_id', $user)->lockForUpdate()->first();
            abort_unless($membership, 403);
            DB::table('procurement_contract_reminder_preferences')->updateOrInsert(
                ['organization_id' => $organization, 'membership_id' => $membership->id],
                ['enabled' => $data['enabled'], 'obligation_days' => $data['obligation_days'], 'updated_at' => now(), 'created_at' => now()],
            );
            if (! $data['enabled']) {
                $reminders->resolveAll($organization, $user);
            }

            return (int) $membership->id;
        });
        if ($data['enabled']) {
            $reminders->syncMember($organization, $membershipId);
        }

        return $this->settings($request, $reminders);
    }
}
