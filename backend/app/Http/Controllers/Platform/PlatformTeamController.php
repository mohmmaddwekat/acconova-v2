<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\PayStaffMonth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AssignPlatformTeamRequest;
use App\Http\Requests\Platform\PayPlatformTeamRequest;
use App\Http\Requests\Platform\SavePlatformStaffRequest;
use App\Http\Requests\Platform\StoreAdjustmentPlatformTeamRequest;
use App\Models\Organization;
use App\Models\PlatformStaff;
use App\Models\PlatformStaffAdjustment;
use App\Models\PlatformStaffAssignment;
use App\Models\PlatformStaffCommission;
use App\Queries\Platform\PlatformTeamScreenQuery;
use App\Services\Platform\PlatformAudit;
use App\Services\Platform\StaffCommissionService;
use App\Services\Platform\StaffPayroll;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Company team module of the platform admin: staff records, workspace
 * assignments, referral commissions and the monthly payroll sheet.
 */
final class PlatformTeamController extends Controller
{
    public function index(Request $request, PlatformTeamScreenQuery $screen): Response
    {
        $month = $request->query('month', '');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $month) === 1 ? (string) $month : now()->format('Y-m');

        return Inertia::render('Admin/Team', [
            'adminEmail' => (string) $request->user()->email,
            ...$screen->screen($month),
        ]);
    }

    public function storeStaff(SavePlatformStaffRequest $request): JsonResponse
    {
        $staff = PlatformStaff::query()->create([...$request->staff(), 'referral_code' => PlatformStaff::newReferralCode()]);

        PlatformAudit::record('staff.created', $staff->name);

        return response()->json(['ok' => true, 'staff' => PlatformTeamScreenQuery::staffPayload($staff)], 201);
    }

    public function updateStaff(SavePlatformStaffRequest $request, PlatformStaff $staff): JsonResponse
    {
        $staff->update($request->staff());

        PlatformAudit::record('staff.updated', $staff->name);

        return response()->json(['ok' => true, 'staff' => PlatformTeamScreenQuery::staffPayload($staff->refresh())]);
    }

    public function assign(AssignPlatformTeamRequest $request, StaffCommissionService $service): JsonResponse
    {
        $data = $request->validated();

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

    public function storeAdjustment(StoreAdjustmentPlatformTeamRequest $request, StaffPayroll $payroll): JsonResponse
    {
        $data = $request->validated();

        abort_if($payroll->isPaid((int) $data['platform_staff_id'], $data['month']), 422, 'This month is already paid.');

        PlatformStaffAdjustment::query()->create([
            'platform_staff_id' => $data['platform_staff_id'],
            'month' => $data['month'],
            'label' => $data['label'],
            'amount_minor' => (int) round(((float) $data['amount']) * 100),
            'created_by_user_id' => $request->user()->id,
        ]);

        return response()->json(['ok' => true], 201);
    }

    public function destroyAdjustment(PlatformStaffAdjustment $adjustment, StaffPayroll $payroll): JsonResponse
    {
        abort_if($payroll->isPaid($adjustment->platform_staff_id, $adjustment->month), 422, 'This month is already paid.');

        $adjustment->delete();

        return response()->json(['ok' => true]);
    }

    public function pay(PayPlatformTeamRequest $request, PlatformStaff $staff, PayStaffMonth $pay): JsonResponse
    {
        $month = $request->validated('month');

        $pay->execute($request->user(), $staff, $month);

        PlatformAudit::record('payroll.paid', $staff->name, ['month' => $month]);

        return response()->json(['ok' => true]);
    }
}
