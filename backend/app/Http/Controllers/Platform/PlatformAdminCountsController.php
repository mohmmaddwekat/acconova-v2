<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformAdminCounts;
use Illuminate\Http\JsonResponse;

final class PlatformAdminCountsController extends Controller
{
    /**
     * Return the pending-work counters for the admin shell.
     */
    public function __invoke(PlatformAdminCounts $counts): JsonResponse
    {
        return response()->json($counts->snapshot());
    }
}
