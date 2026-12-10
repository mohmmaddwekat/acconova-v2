<?php

namespace App\Services\Platform;

use App\Models\Organization;
use App\Models\PlatformStaff;
use App\Models\PlatformStaffAssignment;
use App\Models\PlatformStaffCommission;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Links customer workspaces to company staff and turns the payments those
 * workspaces make into commissions.
 */
final class StaffCommissionService
{
    /**
     * Assign (or re-assign) a workspace to a staff member.
     */
    public function assign(
        Organization $organization,
        PlatformStaff $staff,
        string $source = PlatformStaffAssignment::SOURCE_MANUAL,
        ?int $assignedByUserId = null,
    ): PlatformStaffAssignment {
        return PlatformStaffAssignment::query()->updateOrCreate(
            ['organization_id' => $organization->id],
            [
                'platform_staff_id' => $staff->id,
                'source' => $source,
                'assigned_by_user_id' => $assignedByUserId,
                'assigned_at' => now(),
            ],
        );
    }

    /**
     * Credit a brand-new workspace to the staff member who owns the referral
     * code. A workspace that already has an owner is never re-assigned.
     */
    public function claimReferral(Organization $organization, ?string $code): ?PlatformStaffAssignment
    {
        $code = strtoupper(trim((string) $code));

        if ($code === '') {
            return null;
        }

        $staff = PlatformStaff::query()
            ->where('referral_code', $code)
            ->where('status', 'active')
            ->first();

        if (! $staff || PlatformStaffAssignment::query()->where('organization_id', $organization->id)->exists()) {
            return null;
        }

        return $this->assign($organization, $staff, PlatformStaffAssignment::SOURCE_REFERRAL);
    }

    /**
     * Record the commission earned by one confirmed payment, at most once per
     * payment, and never let a commission problem break the payment itself.
     */
    public function recordPaymentSafely(
        int $organizationId,
        string $sourceKey,
        int $baseMinor,
        string $currency,
        ?CarbonInterface $paidAt,
    ): void {
        try {
            $this->recordPayment($organizationId, $sourceKey, $baseMinor, $currency, $paidAt ?? now());
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function recordPayment(
        int $organizationId,
        string $sourceKey,
        int $baseMinor,
        string $currency,
        CarbonInterface $paidAt,
    ): ?PlatformStaffCommission {
        if ($baseMinor <= 0) {
            return null;
        }

        $assignment = PlatformStaffAssignment::query()
            ->with('staff')
            ->where('organization_id', $organizationId)
            ->first();
        $staff = $assignment?->staff;

        if (! $assignment || ! $staff || $staff->status !== 'active') {
            return null;
        }

        if (
            $staff->commission_months !== null
            && $assignment->assigned_at->copy()->addMonths($staff->commission_months)->lt($paidAt)
        ) {
            return null;
        }

        $commission = $this->commissionFor($staff, $baseMinor);

        if ($commission <= 0) {
            return null;
        }

        return PlatformStaffCommission::query()->firstOrCreate(
            ['source_key' => $sourceKey],
            [
                'platform_staff_id' => $staff->id,
                'organization_id' => $organizationId,
                'base_amount_minor' => $baseMinor,
                'commission_minor' => $commission,
                'currency' => strtoupper($currency),
                'status' => PlatformStaffCommission::STATUS_APPROVED,
                'earned_at' => $paidAt,
            ],
        );
    }

    private function commissionFor(PlatformStaff $staff, int $baseMinor): int
    {
        if ($staff->commission_type === 'fixed') {
            return $staff->commission_fixed_minor;
        }

        return intdiv($baseMinor * $staff->commission_rate_bp + 5000, 10000);
    }
}
