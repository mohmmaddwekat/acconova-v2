<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ViewStaffWorkforceRequest;
use App\Queries\Staff\StaffWorkforceQuery;
use App\Services\Staff\Workforce\StaffAccrualDesk;
use App\Services\Staff\Workforce\StaffAttendanceDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffWorkforceController extends Controller
{
    /**
     * Return attendance and recurring workforce adjustments in the permitted
     * employee scope.
     */
    public function index(ViewStaffWorkforceRequest $request, string $staff, StaffWorkforceQuery $workforce): JsonResponse
    {
        return response()->json($workforce->forMember($request->member()));
    }

    /**
     * Record attendance separately from payroll authority.
     */
    public function attendance(
        Request $request,
        string $staff,
    ): JsonResponse {
        return app(StaffAttendanceDesk::class)->attendance($request, $staff);
    }

    /**
     * Create a recurring payroll adjustment.
     */
    public function adjustment(
        Request $request,
        string $staff,
    ): JsonResponse {
        return app(StaffAttendanceDesk::class)->adjustment($request, $staff);
    }

    /**
     * Stop one recurring payroll adjustment.
     */
    public function stopAdjustment(
        Request $request,
        string $staff,
        string $adjustment,
    ): JsonResponse {
        return app(StaffAttendanceDesk::class)->stopAdjustment($request, $staff, $adjustment);
    }

    /**
     * Accrue eligible recurring payroll rules through one month.
     */
    public function accrue(
        Request $request,
        string $staff,
    ): JsonResponse {
        return app(StaffAccrualDesk::class)->accrue($request, $staff);
    }
}
