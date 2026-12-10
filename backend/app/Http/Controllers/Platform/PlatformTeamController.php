<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\PlatformStaff;
use App\Models\PlatformStaffAdjustment;
use App\Models\PlatformStaffAssignment;
use App\Models\PlatformStaffCommission;
use App\Models\PlatformStaffPayroll;
use App\Services\Platform\PlatformAudit;
use App\Services\Platform\PlatformTeamDefaults;
use App\Services\Platform\StaffCommissionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Company team module of the platform admin: staff records, workspace
 * assignments, referral commissions and the monthly payroll sheet.
 */
final class PlatformTeamController extends Controller
{
    public function index(Request $request): Response
    {
        $month = $this->month((string) $request->query('month', ''));

        return Inertia::render('Admin/Team', [
            'adminEmail' => (string) $request->user()->email,
            'month' => $month,
            'defaults' => PlatformTeamDefaults::values(),
            'staff' => PlatformStaff::query()
                ->withCount('assignments')
                ->orderBy('name')
                ->get()
                ->map(fn (PlatformStaff $staff): array => $this->staffPayload($staff))
                ->values()
                ->all(),
            'assignments' => PlatformStaffAssignment::query()
                ->with(['organization:id,name', 'staff:id,name'])
                ->latest('assigned_at')
                ->limit(500)
                ->get()
                ->map(fn (PlatformStaffAssignment $assignment): array => [
                    'organization_id' => (int) $assignment->organization_id,
                    'organization' => (string) $assignment->organization?->name,
                    'staff_id' => (int) $assignment->platform_staff_id,
                    'staff' => (string) $assignment->staff?->name,
                    'source' => $assignment->source,
                    'assigned_at' => $assignment->assigned_at->toIso8601String(),
                ])
                ->values()
                ->all(),
            'organizations' => Organization::query()
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name'])
                ->map(fn (Organization $organization): array => [
                    'id' => (int) $organization->id,
                    'name' => (string) $organization->name,
                ])
                ->values()
                ->all(),
            'commissions' => PlatformStaffCommission::query()
                ->with(['organization:id,name', 'staff:id,name'])
                ->latest('earned_at')
                ->limit(300)
                ->get()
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
                ])
                ->values()
                ->all(),
            'payroll' => $this->payroll($month),
        ]);
    }

    public function storeStaff(Request $request): JsonResponse
    {
        $data = $this->validatedStaff($request);

        $staff = PlatformStaff::query()->create([
            ...$data,
            'referral_code' => PlatformStaff::newReferralCode(),
        ]);

        PlatformAudit::record('staff.created', $staff->name);

        return response()->json(['ok' => true, 'staff' => $this->staffPayload($staff)], 201);
    }

    public function updateStaff(Request $request, PlatformStaff $staff): JsonResponse
    {
        $staff->update($this->validatedStaff($request));

        PlatformAudit::record('staff.updated', $staff->name);

        return response()->json(['ok' => true, 'staff' => $this->staffPayload($staff->refresh())]);
    }

    public function assign(Request $request, StaffCommissionService $service): JsonResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'platform_staff_id' => ['required', 'integer', 'exists:platform_staff,id'],
        ]);

        $service->assign(
            Organization::query()->findOrFail($data['organization_id']),
            PlatformStaff::query()->findOrFail($data['platform_staff_id']),
            PlatformStaffAssignment::SOURCE_MANUAL,
            (int) $request->user()->id,
        );

        PlatformAudit::record('staff.assigned', (string) Organization::query()->find($data['organization_id'])?->name, ['staff_id' => $data['platform_staff_id']]);

        return response()->json(['ok' => true]);
    }

    public function unassign(Organization $organization): JsonResponse
    {
        PlatformAudit::record('staff.unassigned', $organization->name);

        PlatformStaffAssignment::query()->where('organization_id', $organization->id)->delete();

        return response()->json(['ok' => true]);
    }

    public function voidCommission(PlatformStaffCommission $commission): JsonResponse
    {
        abort_unless($commission->status === PlatformStaffCommission::STATUS_APPROVED, 422, 'Only unpaid commissions can be voided.');

        $commission->update(['status' => PlatformStaffCommission::STATUS_VOID]);

        PlatformAudit::record('commission.voided', (string) $commission->id, ['amount_minor' => $commission->commission_minor]);

        return response()->json(['ok' => true]);
    }

    public function storeAdjustment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform_staff_id' => ['required', 'integer', 'exists:platform_staff,id'],
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'label' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'between:-1000000,1000000', 'not_in:0'],
        ]);

        abort_if($this->isPaid((int) $data['platform_staff_id'], $data['month']), 422, 'This month is already paid.');

        PlatformStaffAdjustment::query()->create([
            'platform_staff_id' => $data['platform_staff_id'],
            'month' => $data['month'],
            'label' => $data['label'],
            'amount_minor' => (int) round(((float) $data['amount']) * 100),
            'created_by_user_id' => $request->user()->id,
        ]);

        return response()->json(['ok' => true], 201);
    }

    public function destroyAdjustment(PlatformStaffAdjustment $adjustment): JsonResponse
    {
        abort_if($this->isPaid($adjustment->platform_staff_id, $adjustment->month), 422, 'This month is already paid.');

        $adjustment->delete();

        return response()->json(['ok' => true]);
    }

    public function pay(Request $request, PlatformStaff $staff): JsonResponse
    {
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);
        $month = $data['month'];

        abort_if($month > now()->format('Y-m'), 422, 'A future month cannot be paid.');

        DB::transaction(function () use ($staff, $month, $request): void {
            $locked = PlatformStaff::query()->whereKey($staff->id)->lockForUpdate()->firstOrFail();

            abort_if($this->isPaid($locked->id, $month), 422, 'This month is already paid.');

            $row = $this->payrollRow($locked, $month);
            $now = now();

            PlatformStaffPayroll::query()->create([
                'platform_staff_id' => $locked->id,
                'month' => $month,
                'base_minor' => $row['base_minor'],
                'commissions_minor' => $row['commissions_minor'],
                'adjustments_minor' => $row['adjustments_minor'],
                'total_minor' => $row['total_minor'],
                'currency' => $locked->currency,
                'paid_at' => $now,
                'paid_by_user_id' => $request->user()->id,
            ]);

            $this->monthCommissions($locked, $month)
                ->update(['status' => PlatformStaffCommission::STATUS_PAID, 'paid_at' => $now]);
        });

        PlatformAudit::record('payroll.paid', $staff->name, ['month' => $month]);

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedStaff(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'department' => ['required', Rule::in(PlatformStaff::DEPARTMENTS)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'base_salary' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'currency' => ['required', 'string', 'size:3'],
            'starts_on' => ['nullable', 'date'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'commission_type' => ['required', Rule::in(PlatformStaff::COMMISSION_TYPES)],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'commission_fixed' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'commission_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return [
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'department' => $data['department'],
            'job_title' => $data['job_title'] ?? null,
            'base_salary_minor' => (int) round(((float) $data['base_salary']) * 100),
            'currency' => strtoupper($data['currency']),
            'starts_on' => $data['starts_on'] ?? null,
            'status' => $data['status'],
            'commission_type' => $data['commission_type'],
            'commission_rate_bp' => (int) round(((float) ($data['commission_rate'] ?? 0)) * 100),
            'commission_fixed_minor' => (int) round(((float) ($data['commission_fixed'] ?? 0)) * 100),
            'commission_months' => $data['commission_months'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function staffPayload(PlatformStaff $staff): array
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

    /**
     * @return list<array<string, mixed>>
     */
    private function payroll(string $month): array
    {
        return PlatformStaff::query()
            ->orderBy('name')
            ->get()
            ->map(fn (PlatformStaff $staff): ?array => $this->payrollRow($staff, $month))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * One staff member's sheet for a month: the frozen snapshot once paid,
     * otherwise the live figures.
     *
     * @return array<string, mixed>
     */
    private function payrollRow(PlatformStaff $staff, string $month): array
    {
        $paid = PlatformStaffPayroll::query()
            ->where('platform_staff_id', $staff->id)
            ->where('month', $month)
            ->first();
        $adjustments = PlatformStaffAdjustment::query()
            ->where('platform_staff_id', $staff->id)
            ->where('month', $month)
            ->orderBy('id')
            ->get();

        if ($paid) {
            $base = $paid->base_minor;
            $commissions = $paid->commissions_minor;
            $adjustmentTotal = $paid->adjustments_minor;
        } else {
            $monthEnd = CarbonImmutable::createFromFormat('Y-m', $month)->endOfMonth();
            $employed = $staff->status === 'active'
                && ($staff->starts_on === null || $staff->starts_on->lte($monthEnd));
            $base = $employed ? $staff->base_salary_minor : 0;
            $commissions = (int) $this->monthCommissions($staff, $month)->sum('commission_minor');
            $adjustmentTotal = (int) $adjustments->sum('amount_minor');
        }

        $foreign = $this->monthCommissionsQuery($staff, $month)
            ->where('currency', '!=', $staff->currency)
            ->count();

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
            'commission_count' => $this->monthCommissionsQuery($staff, $month)->count(),
            'foreign_currency_count' => $foreign,
            'paid_at' => $paid?->paid_at->toIso8601String(),
            'adjustments' => $adjustments->map(fn (PlatformStaffAdjustment $item): array => [
                'id' => $item->id,
                'label' => $item->label,
                'amount_minor' => $item->amount_minor,
            ])->values()->all(),
        ];
    }

    /**
     * Unpaid, same-currency commissions earned in the month.
     */
    private function monthCommissions(PlatformStaff $staff, string $month): Builder
    {
        return $this->monthCommissionsQuery($staff, $month)
            ->where('status', PlatformStaffCommission::STATUS_APPROVED)
            ->where('currency', $staff->currency);
    }

    private function monthCommissionsQuery(PlatformStaff $staff, string $month): Builder
    {
        $start = CarbonImmutable::createFromFormat('Y-m', $month)->startOfMonth();

        return PlatformStaffCommission::query()
            ->where('platform_staff_id', $staff->id)
            ->where('status', '!=', PlatformStaffCommission::STATUS_VOID)
            ->whereBetween('earned_at', [$start, $start->endOfMonth()]);
    }

    private function isPaid(int $staffId, string $month): bool
    {
        return PlatformStaffPayroll::query()
            ->where('platform_staff_id', $staffId)
            ->where('month', $month)
            ->exists();
    }

    private function month(string $value): string
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1
            ? $value
            : now()->format('Y-m');
    }
}
