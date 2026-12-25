<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreStaffSalaryChangeRequest;
use App\Http\Requests\Staff\UpdateStaffSalaryChangeRequest;
use App\Services\Staff\StaffMonthlyEntitlementService;
use App\Services\Staff\StaffSalaryChanges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffSalaryChangeController extends Controller
{
    public function __construct(private readonly StaffSalaryChanges $changes) {}

    /**
     * Return the employee's current rate and auditable salary-change history.
     */
    public function index(Request $request, string $staff): JsonResponse
    {
        return $this->changes->index($request, $staff);
    }

    /**
     * Record a salary change effective on a date, optionally temporary with `until_on`.
     */
    public function store(StoreStaffSalaryChangeRequest $request, string $staff, StaffMonthlyEntitlementService $entitlements): JsonResponse
    {
        return $this->changes->store($request, $staff, $entitlements);
    }

    /**
     * Fix a rate typed wrongly without touching the date.
     */
    public function update(UpdateStaffSalaryChangeRequest $request, string $staff, string $entry, StaffMonthlyEntitlementService $entitlements): JsonResponse
    {
        return $this->changes->update($request, $staff, $entry, $entitlements);
    }

    /**
     * Cancel a salary change recorded by mistake.
     */
    public function destroy(Request $request, string $staff, string $entry, StaffMonthlyEntitlementService $entitlements): JsonResponse
    {
        return $this->changes->destroy($request, $staff, $entry, $entitlements);
    }
}
