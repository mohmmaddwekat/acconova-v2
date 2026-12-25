<?php

namespace App\Services\Platform;

use App\Models\PlatformStaff;
use App\Models\PlatformStaffAdjustment;
use App\Models\PlatformStaffCommission;
use App\Models\PlatformStaffPayroll;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The monthly payroll sheet of the company team: the live figures, or a frozen snapshot once the month is paid.
 */
class StaffPayroll
{
    /**
     * @return list<array<string, mixed>>
     */
    public function sheet(string $month): array
    {
        return PlatformStaff::query()->orderBy('name')->get()->map(fn (PlatformStaff $staff): array => $this->row($staff, $month))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function row(PlatformStaff $staff, string $month): array
    {
        $paid = PlatformStaffPayroll::query()->where('platform_staff_id', $staff->id)->where('month', $month)->first();
        $adjustments = PlatformStaffAdjustment::query()->where('platform_staff_id', $staff->id)->where('month', $month)->orderBy('id')->get();

        if ($paid) {
            $base = $paid->base_minor;
            $commissions = $paid->commissions_minor;
            $adjustmentTotal = $paid->adjustments_minor;
        } else {
            $monthEnd = CarbonImmutable::createFromFormat('Y-m', $month)->endOfMonth();
            $employed = $staff->status === 'active' && ($staff->starts_on === null || $staff->starts_on->lte($monthEnd));
            $base = $employed ? $staff->base_salary_minor : 0;
            $commissions = (int) $this->payableCommissions($staff, $month)->sum('commission_minor');
            $adjustmentTotal = (int) $adjustments->sum('amount_minor');
        }

        return [
            'staff_id' => $staff->id,
            'name' => $staff->name,
            'department' => $staff->department,
            'status' => $staff->status,
            'currency' => $staff->currency,
            'base_minor' => $base,
            'commissions_minor' => $commissions,
            'adjustments_minor' => $adjustmentTotal,
            'total_minor' => $base + $commissions + $adjustmentTotal,
            'commission_count' => $this->monthCommissions($staff, $month)->count(),
            'foreign_currency_count' => $this->monthCommissions($staff, $month)->where('currency', '!=', $staff->currency)->count(),
            'paid_at' => $paid?->paid_at->toIso8601String(),
            'adjustments' => $adjustments->map(fn (PlatformStaffAdjustment $item): array => [
                'id' => $item->id,
                'label' => $item->label,
                'amount_minor' => $item->amount_minor,
            ])->values()->all(),
        ];
    }

    public function isPaid(int $staffId, string $month): bool
    {
        return PlatformStaffPayroll::query()->where('platform_staff_id', $staffId)->where('month', $month)->exists();
    }

    /**
     * Unpaid, same-currency commissions earned in the month.
     *
     * @return Builder<PlatformStaffCommission>
     */
    public function payableCommissions(PlatformStaff $staff, string $month): Builder
    {
        return $this->monthCommissions($staff, $month)
            ->where('status', PlatformStaffCommission::STATUS_APPROVED)
            ->where('currency', $staff->currency);
    }

    /**
     * @return Builder<PlatformStaffCommission>
     */
    private function monthCommissions(PlatformStaff $staff, string $month): Builder
    {
        $start = CarbonImmutable::createFromFormat('Y-m', $month)->startOfMonth();

        return PlatformStaffCommission::query()
            ->where('platform_staff_id', $staff->id)
            ->where('status', '!=', PlatformStaffCommission::STATUS_VOID)
            ->whereBetween('earned_at', [$start, $start->endOfMonth()]);
    }
}
