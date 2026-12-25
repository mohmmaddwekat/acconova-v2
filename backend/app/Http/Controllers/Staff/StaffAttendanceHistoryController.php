<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StaffAttendanceHistoryRequest;
use App\Services\Staff\Screens\StaffAttendanceHistoryScreen;
use Illuminate\Http\JsonResponse;

class StaffAttendanceHistoryController extends Controller
{
    /**
     * Return one employee's attendance history and complete monthly payroll statement from the employee start
     * date through the current month. See StaffAttendanceHistoryScreen for the payroll semantics.
     */
    public function __invoke(StaffAttendanceHistoryRequest $request, string $staff, StaffAttendanceHistoryScreen $history): JsonResponse
    {
        return $history->handle($request, $staff);
    }
}
