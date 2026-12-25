<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\Staff\StaffTransactionImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffTransactionImportController extends Controller
{
    /**
     * Import manual payroll transactions (payments, bonuses, deductions, advances) from an uploaded sheet.
     * Salary/work and overtime are deliberately excluded: they are derived from attendance and pay terms.
     */
    public function __invoke(Request $request): JsonResponse
    {
        return app(StaffTransactionImporter::class)->import($request);
    }
}
