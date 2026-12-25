<?php

namespace App\Queries\Platform;

use App\Models\Organization;
use App\Models\PlatformStaff;
use App\Models\PlatformStaffAssignment;
use App\Models\PlatformStaffCommission;
use App\Services\Platform\PlatformTeamDefaults;
use App\Services\Platform\StaffPayroll;

/**
 * What the Team admin screen shows: staff, workspace assignments, commissions and the month's payroll sheet.
 */
class PlatformTeamScreenQuery
{
    public function __construct(private StaffPayroll $payroll) {}

    /**
     * @return array<string, mixed>
     */
    public function screen(string $month): array
    {
        return [
            'month' => $month,
            'defaults' => PlatformTeamDefaults::values(),
            'staff' => PlatformStaff::query()->withCount('assignments')->orderBy('name')->get()
                ->map(fn (PlatformStaff $staff): array => self::staffPayload($staff))->values()->all(),
            'assignments' => PlatformStaffAssignment::query()->with(['organization:id,name', 'staff:id,name'])->latest('assigned_at')->limit(500)->get()
                ->map(fn (PlatformStaffAssignment $assignment): array => [
                    'organization_id' => (int) $assignment->organization_id,
                    'organization' => (string) $assignment->organization?->name,
                    'staff_id' => (int) $assignment->platform_staff_id,
                    'staff' => (string) $assignment->staff?->name,
                    'source' => $assignment->source,
                    'assigned_at' => $assignment->assigned_at->toIso8601String(),
                ])->values()->all(),
            'organizations' => Organization::query()->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (Organization $organization): array => ['id' => (int) $organization->id, 'name' => (string) $organization->name])->values()->all(),
            'commissions' => PlatformStaffCommission::query()->with(['organization:id,name', 'staff:id,name'])->latest('earned_at')->limit(300)->get()
                ->map(fn (PlatformStaffCommission $commission): array => [
                    'id' => $commission->id,
                    'staff_id' => (int) $commission->platform_staff_id,
                    'staff' => (string) $commission->staff?->name,
                    'organization' => (string) $commission->organization?->name,
                    'base_amount_minor' => $commission->base_amount_minor,
                    'commission_minor' => $commission->commission_minor,
                    'currency' => $commission->currency,
                    'status' => $commission->status,
                    'earned_at' => $commission->earned_at->toIso8601String(),
                ])->values()->all(),
            'payroll' => $this->payroll->sheet($month),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function staffPayload(PlatformStaff $staff): array
    {
        return [
            'id' => $staff->id,
            'name' => $staff->name,
            'email' => $staff->email,
            'department' => $staff->department,
            'job_title' => $staff->job_title,
            'base_salary_minor' => $staff->base_salary_minor,
            'currency' => $staff->currency,
            'starts_on' => $staff->starts_on?->toDateString(),
            'status' => $staff->status,
            'referral_code' => $staff->referral_code,
            'referral_url' => route('register', ['ref' => $staff->referral_code]),
            'commission_type' => $staff->commission_type,
            'commission_rate_bp' => $staff->commission_rate_bp,
            'commission_fixed_minor' => $staff->commission_fixed_minor,
            'commission_months' => $staff->commission_months,
            'notes' => $staff->notes,
            'organizations_count' => (int) ($staff->assignments_count ?? $staff->assignments()->count()),
        ];
    }
}
