<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\CorrectStaffAdjustmentRequest;
use App\Http\Requests\Staff\CorrectStaffEntryRequest;
use App\Http\Requests\Staff\StaffCorrectionRequest;
use App\Services\Staff\StaffAdjustmentCorrections;
use App\Services\Staff\StaffCorrections;
use Illuminate\Http\JsonResponse;

class StaffCorrectionController extends Controller
{
    public function __construct(private readonly StaffCorrections $corrections) {}

    /**
     * Correct or delete a payroll ledger entry.
     */
    public function entry(CorrectStaffEntryRequest $request, string $staff, string $entry): JsonResponse
    {
        return $this->corrections->entry($request, $staff, $entry);
    }

    /**
     * Correct or delete an attendance record.
     */
    public function attendance(StaffCorrectionRequest $request, string $staff, string $attendance, StaffWorkforceController $workforce): JsonResponse
    {
        return $this->corrections->attendance($request, $staff, $attendance, $workforce);
    }

    /**
     * Correct or delete a recurring payroll adjustment.
     */
    public function adjustment(CorrectStaffAdjustmentRequest $request, string $staff, string $adjustment): JsonResponse
    {
        return app(StaffAdjustmentCorrections::class)->adjustment($request, $staff, $adjustment);
    }

    /**
     * Archive an employee with the reason on record.
     */
    public function destroy(StaffCorrectionRequest $request, string $staff): JsonResponse
    {
        return $this->corrections->destroy($request, $staff);
    }
}
