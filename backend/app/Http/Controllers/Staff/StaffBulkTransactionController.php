<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\IndexStaffBulkTransactionRequest;
use App\Http\Requests\Staff\StoreStaffBulkTransactionRequest;
use App\Services\Staff\Screens\StaffBulkTransactionScreen;
use Illuminate\Http\JsonResponse;

class StaffBulkTransactionController extends Controller
{
    /**
     * Return a paginated roster of the employees the user may pay, with each employee's current balance.
     */
    public function index(IndexStaffBulkTransactionRequest $request, StaffBulkTransactionScreen $screen): JsonResponse
    {
        return $screen->index($request);
    }

    /**
     * Record one payment, bonus, allowance, deduction or advance per selected employee, each with its own amount.
     */
    public function store(StoreStaffBulkTransactionRequest $request, StaffBulkTransactionScreen $screen): JsonResponse
    {
        return $screen->store($request);
    }
}
