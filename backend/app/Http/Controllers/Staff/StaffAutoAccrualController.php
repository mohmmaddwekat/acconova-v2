<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\Staff\Screens\StaffAutoAccrualScreen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffAutoAccrualController extends Controller
{
    public function ledger(Request $request, string $staff, StaffAutoAccrualScreen $screen): JsonResponse
    {
        return $screen->ledger($request, $staff);
    }

    /**
     * Keep the dashboard read path independent from workforce size. Headline figures are aggregated in SQL and
     * only one attendance page is returned.
     */
    public function overview(Request $request, StaffAutoAccrualScreen $screen): JsonResponse
    {
        return $screen->overview($request);
    }
}
