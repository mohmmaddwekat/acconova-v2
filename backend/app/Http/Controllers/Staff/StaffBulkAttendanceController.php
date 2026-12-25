<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\IndexStaffBulkAttendanceRequest;
use App\Http\Requests\Staff\StoreStaffBulkAttendanceRequest;
use App\Services\Staff\Screens\StaffBulkAttendanceScreen;
use Illuminate\Http\JsonResponse;

class StaffBulkAttendanceController extends Controller
{
    /**
     * Return one lightweight, server-paginated attendance roster for a date.
     */
    public function index(IndexStaffBulkAttendanceRequest $request, StaffBulkAttendanceScreen $screen): JsonResponse
    {
        return $screen->index($request);
    }

    /**
     * Save selected employees or the next 250 matching employees.
     */
    public function store(StoreStaffBulkAttendanceRequest $request, StaffBulkAttendanceScreen $screen): JsonResponse
    {
        return $screen->store($request);
    }
}
